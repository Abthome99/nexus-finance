<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Workspaces\Models\Household;
use App\Modules\Workspaces\Models\HouseholdMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExportTest extends TestCase
{
    use RefreshDatabase;

    private function foyer(): array
    {
        $user = User::factory()->create(['email' => 'e2e-export@nexus.local', 'name' => 'E2E TEST export']);
        $household = Household::create(['name' => 'E2E TEST Foyer Export']);
        HouseholdMember::create([
            'household_id' => $household->id, 'user_id' => $user->id, 'role' => 'owner',
        ]);
        $account = Account::create([
            'household_id' => $household->id, 'name' => 'E2E TEST Compte Export',
            'type' => 'courant', 'currency' => 'EUR', 'initial_balance' => 0,
        ]);

        // Données RÉELLES de test : salaire + dépense (jamais de démo codée en dur).
        foreach ([
            ['revenu', 2500.75, '2027-01-05', 'Salaire E2E TEST'],
            ['depense', 85.40, '2027-01-06', 'Courses E2E TEST'],
        ] as [$type, $montant, $date, $desc]) {
            $this->actingAs($user)
                ->withHeader('X-Household-Id', $household->id)
                ->postJson('/api/transactions', [
                    'type' => $type, 'amount' => $montant, 'account_id' => $account->id,
                    'entry_date' => $date, 'description' => $desc,
                ])->assertStatus(201);
        }

        return [$user, $household, $account];
    }

    /** [E2E TEST] CSV : données réelles présentes, BOM UTF-8, séparateur ';', zéro chaîne de démo. */
    public function test_csv_export_contains_real_data(): void
    {
        [$user, $household] = $this->foyer();

        $response = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->get('/api/exports/transactions?format=csv&from=2027-01-01&to=2027-01-31');

        $response->assertStatus(200);
        $content = $response->getContent();

        $this->assertStringStartsWith("\u{FEFF}", $content, 'BOM UTF-8 attendu en tête du CSV');
        $this->assertStringContainsString('Salaire E2E TEST', $content);
        $this->assertStringContainsString('2500,75', $content); // format décimal FR (virgule)
        $this->assertStringContainsString('85,40', $content);
        // Zéro donnée de démo (leçon : l'ancien ExportController renvoyait "Salaire NET DUPONT SARL").
        $this->assertStringNotContainsString('DUPONT', $content);
        $this->assertStringNotContainsString('Carrefour City', $content);
    }

    /** [E2E TEST] XLSX : archive ZIP valide (PK) avec parties OOXML et données réelles. */
    public function test_xlsx_export_is_valid_zip_with_data(): void
    {
        [$user, $household] = $this->foyer();

        $response = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->get('/api/exports/transactions?format=xlsx&from=2027-01-01&to=2027-01-31');

        $response->assertStatus(200);
        $content = $response->getContent();

        // Structure ZIP valide (leçon dompdf : valider la STRUCTURE, pas l'extraction de texte).
        $this->assertStringStartsWith('PK', substr($content, 0, 2));

        $tmp = tempnam(sys_get_temp_dir(), 'xlsx_test_');
        file_put_contents($tmp, $content);
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($tmp) === true, 'Le XLSX doit être une archive ZIP ouverte');

        $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
        $shared = $zip->getFromName('xl/sharedStrings.xml');
        $zip->close();
        unlink($tmp);

        $this->assertNotFalse($sheet);
        $this->assertNotFalse($shared);
        $this->assertStringContainsString('Salaire E2E TEST', $shared);
        $this->assertStringContainsString('<row>', $sheet);
    }

    /** [E2E TEST] PDF : structure valide (%PDF- + %%EOF), données réelles — validation STRUCTURE (leçon dompdf). */
    public function test_pdf_export_structure(): void
    {
        [$user, $household] = $this->foyer();

        $response = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->get('/api/exports/transactions?format=pdf&from=2027-01-01&to=2027-01-31');

        $response->assertStatus(200);
        $content = $response->getContent();

        $this->assertStringStartsWith('%PDF-', $content, 'En-tête PDF attendu');
        $this->assertStringContainsString('%%EOF', $content, 'Marqueur de fin PDF attendu');
        $this->assertGreaterThan(15000, strlen($content), 'PDF trop petit (rendu manquant ?)');
        // Polices subsetées par dompdf : on valide la STRUCTURE, pas l'extraction de texte.
    }

    /** [E2E TEST] Fenêtre from/to respectée : hors fenêtre = absent. */
    public function test_export_respects_date_window(): void
    {
        [$user, $household] = $this->foyer();

        $response = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->get('/api/exports/transactions?format=csv&from=2027-02-01&to=2027-02-28');

        $content = $response->getContent();
        $this->assertStringNotContainsString('Salaire E2E TEST', $content);
    }

    /** [E2E TEST] Accès sans jeton : 401 JSON (jamais 500/HTML — leçon du projet). */
    public function test_export_requires_token(): void
    {
        $response = $this->getJson('/api/exports/transactions?format=csv');
        $response->assertStatus(401);
    }

    /** [E2E TEST] Isolation : l'export ne contient jamais les transactions d'un autre foyer. */
    public function test_export_isolation(): void
    {
        [, $household] = $this->foyer();

        $other = User::factory()->create(['email' => 'e2e-export-autre@nexus.local']);
        $otherHousehold = Household::create(['name' => 'E2E TEST Foyer Export Autre']);
        HouseholdMember::create([
            'household_id' => $otherHousehold->id, 'user_id' => $other->id, 'role' => 'owner',
        ]);
        $otherAccount = Account::create([
            'household_id' => $otherHousehold->id, 'name' => 'E2E TEST Compte Export Autre',
            'type' => 'courant', 'currency' => 'EUR', 'initial_balance' => 0,
        ]);
        $this->actingAs($other)
            ->withHeader('X-Household-Id', $otherHousehold->id)
            ->postJson('/api/transactions', [
                'type' => 'revenu', 'amount' => 7777.77, 'account_id' => $otherAccount->id,
                'entry_date' => '2027-01-15', 'description' => 'Privé E2E TEST EXPORT',
            ])->assertStatus(201);

        $user = User::where('email', 'e2e-export@nexus.local')->firstOrFail();
        $content = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->get('/api/exports/transactions?format=csv&from=2027-01-01&to=2027-01-31')
            ->getContent();

        $this->assertStringNotContainsString('Privé E2E TEST EXPORT', $content, 'Fuite inter-foyers dans l\'export !');
        $this->assertStringNotContainsString('7777,77', $content);
    }
}