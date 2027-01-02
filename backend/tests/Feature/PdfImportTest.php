<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Imports\Models\ImportJob;
use App\Modules\Workspaces\Models\Household;
use App\Modules\Workspaces\Models\HouseholdMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Support\PdfFixture;
use Tests\TestCase;

class PdfImportTest extends TestCase
{
    use RefreshDatabase;

    private function foyer(): array
    {
        $user = User::factory()->create(['email' => 'e2e-pdfimport@nexus.local', 'name' => 'E2E TEST pdfimport']);
        $household = Household::create(['name' => 'E2E TEST Foyer PdfImport']);
        HouseholdMember::create([
            'household_id' => $household->id, 'user_id' => $user->id, 'role' => 'owner',
        ]);
        $account = Account::create([
            'household_id' => $household->id, 'name' => 'E2E TEST Compte PdfImport',
            'type' => 'courant', 'currency' => 'EUR', 'initial_balance' => 0,
        ]);

        return [$user, $household, $account];
    }

    private function uploadPdf(User $user, string $householdId, array $lines): \Illuminate\Testing\TestResponse
    {
        $pdf = PdfFixture::make($lines);

        return $this->actingAs($user)
            ->withHeader('X-Household-Id', $householdId)
            ->post('/api/imports/pdf', [
                'file' => UploadedFile::fake()->createWithContent('releve.pdf', $pdf),
            ]);
    }

    /** [E2E TEST] Extraction locale d'un PDF : dates, libellés, montants signés et soldes. */
    public function test_pdf_extraction(): void
    {
        [$user, $household] = $this->foyer();

        $response = $this->uploadPdf($user, $household->id, [
            '05/01/2027 Salaire TEST 2500,75',
            '06/01/2027 Carrefour TEST -85,40 1200,00', // montant signé + solde
        ]);
        $response->assertStatus(201);

        $data = $response->json('data');
        $this->assertSame('pdf', $data['source']);
        $this->assertSame(2, $data['total_rows']);

        $items = $data['items'];

        // Salaire : positif → revenu, 2500.75 exact (pas de dérive flottante).
        $this->assertSame('revenu', $items[0]['inferred_type']);
        $this->assertTrue(bccomp((string) $items[0]['amount'], '2500.7500', 4) === 0,
            'Montant attendu 2500.75, obtenu '.$items[0]['amount']);
        $this->assertSame('2027-01-05', $items[0]['entry_date']);
        $this->assertStringContainsString('Salaire TEST', $items[0]['label']);

        // Carrefour : token signé prioritaire → dépense -85.40 (le solde 1200,00 est ignoré).
        $this->assertSame('depense', $items[1]['inferred_type']);
        $this->assertTrue(bccomp((string) $items[1]['amount'], '-85.4000', 4) === 0,
            'Montant signé attendu -85.40, obtenu '.$items[1]['amount']);
    }

    /** [E2E TEST] Confirmation : transactions tracées source pdf_import ; re-upload → tout en doublon. */
    public function test_pdf_confirm_and_rededup(): void
    {
        [$user, $household, $account] = $this->foyer();

        $lines = ['05/01/2027 Salaire TEST 2500,75'];
        $jobId = $this->uploadPdf($user, $household->id, $lines)->json('data.id');

        $items = \App\Modules\Imports\Models\ImportItem::where('import_job_id', $jobId)->get();
        $decisions = array_map(fn ($i) => 'accept', $items->pluck('id')->all());

        $confirm = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->postJson("/api/imports/{$jobId}/confirm", [
                'account_id' => $account->id, 'decisions' => $decisions,
            ]);
        $confirm->assertStatus(200);
        $this->assertSame(1, $confirm->json('data.imported'));

        // Traçabilité §21-6 : transaction liée au job, source pdf_import.
        $this->assertDatabaseHas('transactions', [
            'household_id' => $household->id,
            'type' => 'revenu',
            'amount' => 2500.75,
            'source' => 'pdf_import',
        ]);

        // Re-upload du MÊME relevé : détection croisée → duplicate dès le staging.
        $second = $this->uploadPdf($user, $household->id, $lines);
        $second->assertStatus(201);
        $this->assertSame(['duplicate'], array_column($second->json('data.items'), 'status'));
    }

    /** [E2E TEST] PDF sans transaction détectable : 422 honnête, aucun job créé. */
    public function test_pdf_without_transactions_is_rejected(): void
    {
        [$user, $household] = $this->foyer();

        $response = $this->uploadPdf($user, $household->id, [
            'Page sans opération bancaire',
        ]);

        $this->assertSame(422, $response->status());
        $this->assertSame(0, ImportJob::where('household_id', $household->id)->count());
    }

    /** [E2E TEST] Isolation : le PDF d'un autre foyer est inaccessible (404). */
    public function test_pdf_import_isolation(): void
    {
        [, $household] = $this->foyer();

        $other = User::factory()->create(['email' => 'e2e-pdfimport-autre@nexus.local']);
        $otherHousehold = Household::create(['name' => 'E2E TEST Foyer PdfImport Autre']);
        HouseholdMember::create([
            'household_id' => $otherHousehold->id, 'user_id' => $other->id, 'role' => 'owner',
        ]);
        $jobId = $this->uploadPdf($other, $otherHousehold->id, ['05/01/2027 Privé TEST -5,00'])->json('data.id');

        $user = User::where('email', 'e2e-pdfimport@nexus.local')->firstOrFail();
        $response = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->getJson("/api/imports/{$jobId}");

        $this->assertSame(404, $response->status());
    }
}