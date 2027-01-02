<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Categories\Models\Category;
use App\Modules\Transactions\Models\Transaction;
use App\Modules\Workspaces\Models\Household;
use App\Modules\Workspaces\Models\HouseholdMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * [E2E TEST] Actions groupées (§4) + création multiple (§2) + recherche catégories (§6).
 * Cohérence comptable §10 vérifiée : changer le compte d'une transaction RÉÉCRIT son écriture
 * (jamais de double comptage) ; suppression = soft delete + purge (restauration possible).
 * Données TEST E2E.TEST.
 */
class TransactionsBulkTest extends TestCase
{
    use RefreshDatabase;

    private function foyer(string $tag = 'B1'): array
    {
        $user = User::factory()->create(['email' => 'e2e-txbulk-' . $tag . '@nexus.local', 'name' => 'E2E TEST bulk ' . $tag]);
        $household = Household::create(['name' => 'E2E TEST Foyer Bulk ' . $tag]);
        HouseholdMember::create(['household_id' => $household->id, 'user_id' => $user->id, 'role' => 'owner']);
        $a = Account::create(['household_id' => $household->id, 'name' => 'E2E TEST Compte A ' . $tag, 'type' => 'courant', 'currency' => 'EUR', 'initial_balance' => 1000]);
        $b = Account::create(['household_id' => $household->id, 'name' => 'E2E TEST Compte B ' . $tag, 'type' => 'courant', 'currency' => 'EUR', 'initial_balance' => 0]);

        return [$user, $household, $a, $b];
    }

    private function tx(User $user, string $hid, array $body): string
    {
        return $this->actingAs($user)->withHeader('X-Household-Id', $hid)
            ->postJson('/api/transactions', $body + ['entry_date' => Carbon::today()->toDateString()])
            ->assertStatus(201)->json('data.id');
    }

    private function nbLignes(string $hid): int
    {
        return DB::table('journal_lines')->join('journals', 'journals.id', '=', 'journal_lines.journal_id')
            ->where('journals.household_id', $hid)->count();
    }

    /** §2 : création multiple en une seule fois + écritures comptables générées. */
    public function test_bulk_create(): void
    {
        [$user, $h, $a] = $this->foyer('create');
        $res = $this->actingAs($user)->withHeader('X-Household-Id', $h->id)
            ->postJson('/api/transactions/bulk/create', ['transactions' => [
                ['type' => 'revenu', 'amount' => 100, 'account_id' => $a->id, 'entry_date' => Carbon::today()->toDateString(), 'description' => 'E2E TEST Salaire 1'],
                ['type' => 'depense', 'amount' => 40, 'account_id' => $a->id, 'entry_date' => Carbon::today()->toDateString(), 'description' => 'E2E TEST Courses 1'],
            ]])->assertStatus(201)->json('data');

        $this->assertSame(2, $res['created'], '2 transactions créées en une fois (§2)');
        $this->assertSame(0, $res['failed']);
        $this->assertSame(4, $this->nbLignes($h->id), '2 écritures × 2 lignes (comptabilité équilibrée)');

        // Échec partiel : une valide + une invalide au niveau SERVICE (virement vers le compte source)
        // → la valide est créée, l'échec remonté proprement (enveloppe {data}, pas de crash).
        $partiel = $this->actingAs($user)->withHeader('X-Household-Id', $h->id)
            ->postJson('/api/transactions/bulk/create', ['transactions' => [
                ['type' => 'revenu', 'amount' => 10, 'account_id' => $a->id, 'entry_date' => Carbon::today()->toDateString(), 'description' => 'E2E TEST Valide partiel'],
                ['type' => 'virement', 'amount' => 10, 'account_id' => $a->id, 'account_id_to' => $a->id, 'entry_date' => Carbon::today()->toDateString()],
            ]])->assertStatus(201)->json('data');
        $this->assertSame(1, $partiel['created'], 'transaction valide créée même si une autre échoue');
        $this->assertSame(1, $partiel['failed'], 'échec signalé (pas de crash)');
    }

    /** §4 : catégorie + statut groupés — colonnes non comptables, soldes inchangés (§10). */
    public function test_bulk_category_and_status(): void
    {
        [$user, $h, $a] = $this->foyer('catstat');
        $id1 = $this->tx($user, $h->id, ['type' => 'depense', 'amount' => 30, 'account_id' => $a->id, 'description' => 'E2E TEST X']);
        $id2 = $this->tx($user, $h->id, ['type' => 'depense', 'amount' => 50, 'account_id' => $a->id, 'description' => 'E2E TEST Y']);

        $cat = $this->actingAs($user)->withHeader('X-Household-Id', $h->id)
            ->postJson('/api/transactions/bulk/category', ['ids' => [$id1, $id2], 'category' => 'E2E.TEST Courses'])->assertStatus(200)->json('data');
        $this->assertSame(2, $cat['updated']);

        $st = $this->actingAs($user)->withHeader('X-Household-Id', $h->id)
            ->postJson('/api/transactions/bulk/status', ['ids' => [$id1, $id2], 'status' => 'a_valider'])->assertStatus(200)->json('data');
        $this->assertSame(2, $st['updated']);

        $liste = $this->actingAs($user)->withHeader('X-Household-Id', $h->id)->getJson('/api/transactions')->assertStatus(200)->json('data');
        foreach ($liste as $t) {
            $this->assertSame('E2E.TEST Courses', $t['category'], 'catégorie groupée appliquée');
            $this->assertSame('a_valider', $t['status'], 'statut groupé appliqué');
        }
    }

    /** §4 + §10 : changement de compte groupé — écriture RÉÉCRITE (pas additionnée), soldes cohérents. */
    public function test_bulk_account_rewrites_journal(): void
    {
        [$user, $h, $a, $b] = $this->foyer('acct');
        $id = $this->tx($user, $h->id, ['type' => 'depense', 'amount' => 300, 'account_id' => $a->id, 'description' => 'E2E TEST Dépense A']);
        $before = $this->nbLignes($h->id); // 2 lignes (PL-DEPENSE + compte A)

        $res = $this->actingAs($user)->withHeader('X-Household-Id', $h->id)
            ->postJson('/api/transactions/bulk/account', ['ids' => [$id], 'account_id' => $b->id])->assertStatus(200)->json('data');
        $this->assertSame(1, $res['updated']);

        // Réécriture, pas accumulation : toujours 2 lignes (l'ancienne purge, la nouvelle remplace).
        $this->assertSame($before, $this->nbLignes($h->id), 'réécriture comptable sans double comptage (§10)');

        $t = Transaction::find($id);
        $this->assertSame($b->id, $t->account_id, 'transaction now sur le compte B');
    }

    /** §4 : suppression groupée = soft delete + purge comptable ; restauration possible. */
    public function test_bulk_delete_soft_and_restorable(): void
    {
        [$user, $h, $a] = $this->foyer('del');
        $id1 = $this->tx($user, $h->id, ['type' => 'depense', 'amount' => 20, 'account_id' => $a->id, 'description' => 'E2E TEST D1']);
        $id2 = $this->tx($user, $h->id, ['type' => 'depense', 'amount' => 30, 'account_id' => $a->id, 'description' => 'E2E TEST D2']);

        $res = $this->actingAs($user)->withHeader('X-Household-Id', $h->id)
            ->postJson('/api/transactions/bulk/delete', ['ids' => [$id1, $id2]])->assertStatus(200)->json('data');
        $this->assertSame(2, $res['deleted']);

        $liste = $this->actingAs($user)->withHeader('X-Household-Id', $h->id)->getJson('/api/transactions')->assertStatus(200)->json('data');
        $ids = array_map(fn ($t) => $t['id'], $liste);
        $this->assertNotContains($id1, $ids);
        $this->assertNotContains($id2, $ids);

        // Purge comptable : plus de lignes orphelines pour ce foyer (les 2 écritures supprimées).
        $this->assertSame(0, $this->nbLignes($h->id), 'écritures purgées (pas de montant orphelin)');

        // Restauration possible via l'endpoint existant.
        $this->actingAs($user)->withHeader('X-Household-Id', $h->id)
            ->postJson('/api/transactions/' . $id1 . '/restore')->assertStatus(200);
        $this->assertSame(2, $this->nbLignes($h->id), 'restauration : écriture recreée');
    }

    /** Garde UUID → 422 (jamais 500) sur identifiant malformé dans un groupage. */
    public function test_bulk_uuid_guard(): void
    {
        [$user, $h, $a] = $this->foyer('guard');
        $id = $this->tx($user, $h->id, ['type' => 'depense', 'amount' => 10, 'account_id' => $a->id, 'description' => 'E2E TEST G']);

        $this->actingAs($user)->withHeader('X-Household-Id', $h->id)
            ->postJson('/api/transactions/bulk/category', ['ids' => ['pas-un-uuid'], 'category' => 'X'])->assertStatus(422);
        $this->actingAs($user)->withHeader('X-Household-Id', $h->id)
            ->postJson('/api/transactions/bulk/delete', ['ids' => []])->assertStatus(422);

        // Transaction intacte après les tentatives.
        $this->assertNotNull(Transaction::find($id));
    }

    /** Isolation : le groupage d'un foyer ne touche jamais les transactions d'un autre. */
    public function test_bulk_isolation(): void
    {
        [$user, $hA, $aA] = $this->foyer('isoA');
        $hB = Household::create(['name' => 'E2E TEST Foyer Bulk isoB']);
        HouseholdMember::create(['household_id' => $hB->id, 'user_id' => $user->id, 'role' => 'owner']);
        $bB = Account::create(['household_id' => $hB->id, 'name' => 'E2E TEST Compte B iso', 'type' => 'courant', 'currency' => 'EUR', 'initial_balance' => 0]);
        $idB = $this->tx($user, $hB->id, ['type' => 'depense', 'amount' => 77, 'account_id' => $bB->id, 'description' => 'E2E TEST B secret']);

        // Suppression demandée depuis le foyer A avec l'id du foyer B → aucune transaction touchée.
        $this->actingAs($user)->withHeader('X-Household-Id', $hA->id)
            ->postJson('/api/transactions/bulk/delete', ['ids' => [$idB]])->assertStatus(200);
        $this->assertNotNull(Transaction::find($idB), 'transaction du foyer B intacte (isolation)');
    }

    /** §6 : recherche dans la liste des catégories. */
    public function test_category_search(): void
    {
        [$user, $h] = $this->foyer('catsearch');
        Category::create(['household_id' => $h->id, 'name' => 'E2E.TEST Courses alimentaires', 'type' => 'depense', 'color' => '#22d3ee']);
        Category::create(['household_id' => $h->id, 'name' => 'E2E.TEST Logement', 'type' => 'depense', 'color' => '#22d3ee']);

        $all = $this->actingAs($user)->withHeader('X-Household-Id', $h->id)->getJson('/api/categories')->assertStatus(200)->json('data');
        $this->assertCount(2, $all);

        $searched = $this->actingAs($user)->withHeader('X-Household-Id', $h->id)
            ->getJson('/api/categories?search=Courses')->assertStatus(200)->json('data');
        $this->assertCount(1, $searched, 'recherche catégorie filtrée (§6)');
        $this->assertSame('E2E.TEST Courses alimentaires', $searched[0]['name']);
    }
}