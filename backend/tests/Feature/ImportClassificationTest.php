<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Categories\Models\Category;
use App\Modules\Transactions\Models\Transaction;
use App\Modules\Workspaces\Models\Household;
use App\Modules\Workspaces\Models\HouseholdMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class ImportClassificationTest extends TestCase
{
    use RefreshDatabase;

    private function foyer(): array
    {
        $user = User::factory()->create(['email' => 'e2e-classif@nexus.local', 'name' => 'E2E TEST classification']);
        $household = Household::create(['name' => 'E2E TEST Foyer Classification']);
        HouseholdMember::create([
            'household_id' => $household->id, 'user_id' => $user->id, 'role' => 'owner',
        ]);
        $account = Account::create([
            'household_id' => $household->id, 'name' => 'E2E TEST Compte Classif',
            'type' => 'courant', 'currency' => 'EUR', 'initial_balance' => 0,
        ]);

        return [$user, $household, $account];
    }

    private function categoriser(Household $household, string $name, string $type = 'depense'): Category
    {
        return Category::create(['household_id' => $household->id, 'name' => $name, 'type' => $type]);
    }

    private function upload(User $user, string $householdId, string $csv): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($user)
            ->withHeader('X-Household-Id', $householdId)
            ->post('/api/imports', ['file' => UploadedFile::fake()->createWithContent('releve.csv', $csv)]);
    }

    /** [E2E TEST] §4B : classification automatique par catégories EXISTANTES du foyer + cas ambigus ≠ classés à l'aveugle. */
    public function test_auto_classification_suggests_existing_categories(): void
    {
        [$user, $household, $account] = $this->foyer();

        $this->categoriser($household, 'Salaire', 'revenu');
        $this->categoriser($household, 'Alimentation');
        // Deux catégories au score égal sur « travaux maison jardin » → ambiguïté assumée.
        $this->categoriser($household, 'Maison Travaux');
        $this->categoriser($household, 'Travaux Jardin');

        $csv = implode("\n", [
            '05/01/2027;Versement Salaire mensuel;2 500,00',   // → Salaire (revenu)
            '06/01/2027;Carrefour Alimentation courses;-85,40', // → Alimentation (distinctif ≥ 4 car.)
            '07/01/2027;Travaux maison jardin;-1 200,00',       // ambigu : Maison Travaux == Travaux Jardin → null
            '08/01/2027;Paiment CB inconnu;-12,00',             // aucun motif distinctif → null (validation humaine)
        ]);

        $response = $this->upload($user, $household->id, $csv);
        $response->assertStatus(201);

        $items = $response->json('data.items');
        $this->assertCount(4, $items);
        $this->assertSame('Salaire', $items[0]['category']);
        $this->assertSame('Alimentation', $items[1]['category']);
        $this->assertNull($items[2]['category'], 'Cas ambigu : aucune proposition à l\'aveugle');
        $this->assertNull($items[3]['category'], 'Sans motif distinctif : validation humaine');
    }

    /** [E2E TEST] §4B : le signe du relevé interdit le travers de type (une dépense ne se classe pas en revenu). */
    public function test_classification_never_crosses_types(): void
    {
        [$user, $household] = $this->foyer();

        $this->categoriser($household, 'Salaire', 'revenu'); // seule catégorie « Salaire » est un revenu

        $csv = "05/01/2027;Salaire;-50,00\n"; // montant NÉGATIF → dépense : la catégorie revenu ne doit pas proposer
        $response = $this->upload($user, $household->id, $csv);
        $response->assertStatus(201);

        $this->assertSame('depense', $response->json('data.items.0.inferred_type'));
        $this->assertNull($response->json('data.items.0.category'));
    }

    /** [E2E TEST] §4B : validation humaine — override de catégorie à la confirmation (catégorie existante), sinon proposition auto. */
    public function test_confirmation_applies_human_override_and_auto_category(): void
    {
        [$user, $household, $account] = $this->foyer();

        $transport = $this->categoriser($household, 'Transport');
        $this->categoriser($household, 'Alimentation');

        $csv = "05/01/2027;Carrefour Alimentation;-85,40\n06/01/2027;Total Energies carburant;-60,00\n";
        $response = $this->upload($user, $household->id, $csv);
        $response->assertStatus(201);

        $items = $response->json('data.items');
        $this->assertSame('Alimentation', $items[0]['category']); // proposition auto (distinctif)
        $this->assertNull($items[1]['category']);                   // « Total Energies carburant » sans catégorie Transport dans le libellé... en fait 'carburant' ne matche pas 'Transport' → null

        $jobId = $response->json('data.id');

        // Override humain : la ligne ambiguë reçoit la catégorie EXISTANTE « Transport ».
        $confirm = $this->actingAs($user)->withHeader('X-Household-Id', $household->id)
            ->postJson("/api/imports/{$jobId}/confirm", [
                'account_id' => $account->id,
                'categories' => [$items[1]['id'] => 'Transport'],
            ]);
        $confirm->assertStatus(200);
        $this->assertSame(2, $confirm->json('data.imported'));

        $txs = Transaction::where('household_id', $household->id)->orderBy('entry_date')->get();
        $this->assertCount(2, $txs);
        $this->assertSame('Alimentation', $txs[0]->category); // proposition auto conservée
        $this->assertSame('Transport', $txs[1]->category);    // override humain appliqué

        // Catégorie inventée à la validation → refus (jamais de catégorie fantôme).
        $csv2 = "05/01/2027;Autre chose;-10,00\n";
        $response2 = $this->upload($user, $household->id, $csv2);
        $jobId2 = $response2->json('data.id');
        $confirm2 = $this->actingAs($user)->withHeader('X-Household-Id', $household->id)
            ->postJson("/api/imports/{$jobId2}/confirm", [
                'account_id' => $account->id,
                'categories' => [$response2->json('data.items.0.id') => 'Catégorie Inventée'],
            ]);
        $confirm2->assertStatus(422);
        $this->assertStringContainsString('Catégorie inconnue', $confirm2->json('message'));
    }

    /** [E2E TEST] Isolation : la classification ne propose que des catégories DU foyer courant. */
    public function test_classification_is_household_scoped(): void
    {
        [$user, $household, $account] = $this->foyer();

        $other = Household::create(['name' => 'E2E TEST Foyer Autre']);
        HouseholdMember::create(['household_id' => $other->id, 'user_id' => $user->id, 'role' => 'owner']);
        Category::create(['household_id' => $other->id, 'name' => 'Alimentation']); // même nom, AUTRE foyer

        $csv = "05/01/2027;Carrefour Alimentation;-85,40\n";
        $response = $this->upload($user, $household->id, $csv); // foyer SANS catégorie « Alimentation »
        $response->assertStatus(201);

        $this->assertNull($response->json('data.items.0.category'), 'Catégorie d\'un autre foyer : jamais proposée');
    }
}
