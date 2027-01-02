<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Workspaces\Models\Household;
use App\Modules\Workspaces\Models\HouseholdMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class CsvImportTest extends TestCase
{
    use RefreshDatabase;

    private function foyer(): array
    {
        $user = User::factory()->create(['email' => 'e2e-import@nexus.local', 'name' => 'E2E TEST import']);
        $household = Household::create(['name' => 'E2E TEST Foyer Import']);
        HouseholdMember::create([
            'household_id' => $household->id, 'user_id' => $user->id, 'role' => 'owner',
        ]);
        $account = Account::create([
            'household_id' => $household->id, 'name' => 'E2E TEST Compte Import',
            'type' => 'courant', 'currency' => 'EUR', 'initial_balance' => 0,
        ]);

        return [$user, $household, $account];
    }

    private function upload(User $user, string $householdId, string $csv): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($user)
            ->withHeader('X-Household-Id', $householdId)
            ->post('/api/imports', ['file' => UploadedFile::fake()->createWithContent('releve.csv', $csv)]);
    }

    /** [E2E TEST] Parsing CSV français (décimales virgule, séparateur ;) + déduction du type par signe. */
    public function test_french_csv_parsing(): void
    {
        [$user, $household, $account] = $this->foyer();

        $csv = "05/01/2027;Salaire TEST;2 500,75\n06/01/2027;Carrefour TEST;-85,40\n";
        $response = $this->upload($user, $household->id, $csv);
        $response->assertStatus(201);

        $items = $response->json('data.items');
        $this->assertCount(2, $items);

        // Salaire : positif → revenu, montant 2500.75 exactement (pas de dérive flottante).
        $this->assertSame('revenu', $items[0]['inferred_type']);
        $this->assertTrue(bccomp((string) $items[0]['amount'], '2500.7500', 4) === 0, 'Montant attendu 2500.75, obtenu '.$items[0]['amount']);
        $this->assertSame('2027-01-05', $items[0]['entry_date']);

        // Carrefour : négatif → dépense, montant absolu 85.40 conservé dans le signe.
        $this->assertSame('depense', $items[1]['inferred_type']);
        $this->assertTrue(bccomp((string) $items[1]['amount'], '-85.4000', 4) === 0);
    }

    /** [E2E TEST] Date ISO (Y-m-d) dans le CSV : parsée sans exception Carbon (régression smoke e2e). */
    public function test_iso_date_is_parsed(): void
    {
        [$user, $household] = $this->foyer();

        $csv = "Date;Libellé;Montant\n2027-01-02;E2E TEST Sonde ISO;64,20\n";
        $response = $this->upload($user, $household->id, $csv);
        $response->assertStatus(201);

        $items = $response->json('data.items');
        $this->assertCount(1, $items);
        $this->assertSame('2027-01-02', $items[0]['entry_date']);
        $this->assertSame('revenu', $items[0]['inferred_type']); // montant positif → revenu
    }

    /** [E2E TEST] En-tête optionnel : « Date;Libellé;Montant » ignoré, les données parsées à l'identique. */
    public function test_optional_header_row_is_skipped(): void
    {
        [$user, $household] = $this->foyer();

        $csv = "Date;Libellé;Montant\n05/01/2027;Salaire TEST;2 500,75\n06/01/2027;Carrefour TEST;-85,40\n";
        $response = $this->upload($user, $household->id, $csv);
        $response->assertStatus(201);

        $items = $response->json('data.items');
        $this->assertCount(2, $items, 'En-tête ne doit pas créer de transaction');
        $this->assertSame('revenu', $items[0]['inferred_type']);
        $this->assertTrue(bccomp((string) $items[0]['amount'], '2500.7500', 4) === 0);
        $this->assertSame('2027-01-05', $items[0]['entry_date']);
    }

    /** [E2E TEST] Pas de faux positif : une 1re ligne de données contenant des mots-clés n'est pas traitée comme en-tête. */
    public function test_data_row_with_keywords_is_not_treated_as_header(): void
    {
        [$user, $household] = $this->foyer();

        $csv = "05/01/2027;Credit bancaire;-12,00\n";
        $response = $this->upload($user, $household->id, $csv);
        $response->assertStatus(201);

        $items = $response->json('data.items');
        $this->assertCount(1, $items);
        $this->assertSame('depense', $items[0]['inferred_type']);
    }

    /** [E2E TEST] Anti-doublon interne au fichier : la ligne répétée est marquée duplicate. */
    public function test_infile_duplicates_flagged(): void
    {
        [$user, $household] = $this->foyer();

        $csv = "05/01/2027;Doublon TEST;-10,00\n05/01/2027;Doublon TEST;-10,00\n";
        $response = $this->upload($user, $household->id, $csv);
        $response->assertStatus(201);

        $items = $response->json('data.items');
        $statuses = array_column($items, 'status');
        $this->assertSame(['pending', 'duplicate'], $statuses);
    }

    /** [E2E TEST] Validation humaine : acceptation → transactions tracées (source csv_import) ; rejet → rien. */
    public function test_human_validation_creates_traced_transactions(): void
    {
        [$user, $household, $account] = $this->foyer();

        $csv = "05/01/2027;Salaire TEST;2 500,75\n06/01/2027;Carrefour TEST;-85,40\n07/01/2027;ARejected TEST;-12,00\n";
        $jobId = $this->upload($user, $household->id, $csv)->json('data.id');

        $items = \App\Modules\Imports\Models\ImportItem::where('import_job_id', $jobId)->get();
        $decisions = [];
        foreach ($items as $item) {
            // La 3e ligne est rejetée explicitement (validation humaine).
            $decisions[$item->id] = str_contains($item->label, 'ARejected') ? 'reject' : 'accept';
        }

        $confirm = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->postJson("/api/imports/{$jobId}/confirm", [
                'account_id' => $account->id,
                'decisions' => $decisions,
            ]);
        $confirm->assertStatus(200);
        $this->assertSame(2, $confirm->json('data.imported'));

        // Traçabilité : transactions source csv_import avec descriptions liées au libellé.
        $this->assertDatabaseHas('transactions', [
            'household_id' => $household->id,
            'type' => 'revenu',
            'amount' => 2500.75,
            'source' => 'csv_import',
        ]);
        $this->assertDatabaseMissing('transactions', [
            'household_id' => $household->id,
            'description' => 'Import CSV : ARejected TEST',
        ]);
    }

    /** [E2E TEST] Re-import du même relevé : tout est détecté doublon (anti-double croisé). */
    public function test_reimport_same_statement_flags_duplicates(): void
    {
        [$user, $household, $account] = $this->foyer();

        $csv = "05/01/2027;Salaire TEST;2 500,75\n";
        $jobId = $this->upload($user, $household->id, $csv)->json('data.id');

        $items = \App\Modules\Imports\Models\ImportItem::where('import_job_id', $jobId)->get();
        $decisions = array_map(fn ($i) => 'accept', $items->pluck('id')->all());
        $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->postJson("/api/imports/{$jobId}/confirm", [
                'account_id' => $account->id, 'decisions' => $decisions,
            ])->assertStatus(200);

        // Même fichier re-déposé : la ligne doit être marquée duplicate dès le staging.
        $secondJob = $this->upload($user, $household->id, $csv);
        $secondJob->assertStatus(201);
        $this->assertSame(['duplicate'], array_column($secondJob->json('data.items'), 'status'));

        // Et confirmer le 2e job n'intègre RIEN (pas de double comptabilisation).
        $items2 = \App\Modules\Imports\Models\ImportItem::where('import_job_id', $secondJob->json('data.id'))->get();
        $confirm2 = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->postJson("/api/imports/{$secondJob->json('data.id')}/confirm", [
                'account_id' => $account->id, 'decisions' => [],
            ]);
        $this->assertSame(0, $confirm2->json('data.imported'));
    }

    /** [E2E TEST] CSV invalide : 422 avec message clair, aucun job créé. */
    public function test_invalid_csv_rejected(): void
    {
        [$user, $household] = $this->foyer();

        $response = $this->upload($user, $household->id, "ligne incomplete\nautre;ligne\n");
        $response->assertStatus(422);
        $this->assertSame(0, \App\Modules\Imports\Models\ImportJob::where('household_id', $household->id)->count());
    }

    /** [E2E TEST] Isolation : un job d'un autre foyer est inaccessible (404). */
    public function test_import_isolation(): void
    {
        [$user, $household] = $this->foyer();

        $other = User::factory()->create(['email' => 'e2e-import-autre@nexus.local']);
        $otherHousehold = Household::create(['name' => 'E2E TEST Foyer Import Autre']);
        HouseholdMember::create([
            'household_id' => $otherHousehold->id, 'user_id' => $other->id, 'role' => 'owner',
        ]);
        $jobId = $this->upload($other, $otherHousehold->id, "05/01/2027;Privé TEST;-5,00\n")->json('data.id');

        $response = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->getJson("/api/imports/{$jobId}");

        $this->assertSame(404, $response->status());
    }
}