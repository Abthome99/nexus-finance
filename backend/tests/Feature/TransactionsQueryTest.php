<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Workspaces\Models\Household;
use App\Modules\Workspaces\Models\HouseholdMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * [E2E TEST] Rubrique « Transactions » — recherche/filtres/tri/pagination (§5, §1) et
 * cohérence des indicateurs sur la période filtrée (§9) : remboursement compté en revenus,
 * virements EXCLU des revenus/dépenses (aucune double comptabilisation), décompte des
 * transactions non catégorisées. Données TEST E2E.TEST.
 */
class TransactionsQueryTest extends TestCase
{
    use RefreshDatabase;

    private function foyer(): array
    {
        $user = User::factory()->create(['email' => 'e2e-txquery@nexus.local', 'name' => 'E2E TEST txquery']);
        $household = Household::create(['name' => 'E2E TEST Foyer TxQuery']);
        HouseholdMember::create(['household_id' => $household->id, 'user_id' => $user->id, 'role' => 'owner']);
        $pos = Account::create(['household_id' => $household->id, 'name' => 'E2E TEST Compte Pos', 'type' => 'courant', 'currency' => 'EUR', 'initial_balance' => 1000]);
        $autre = Account::create(['household_id' => $household->id, 'name' => 'E2E TEST Compte Autre', 'type' => 'courant', 'currency' => 'EUR', 'initial_balance' => 0]);

        return [$user, $household, $pos, $autre];
    }

    private function tx(User $user, string $hid, array $body): void
    {
        $this->actingAs($user)->withHeader('X-Household-Id', $hid)
            ->postJson('/api/transactions', $body + ['entry_date' => Carbon::today()->toDateString()])->assertStatus(201);
    }

    private function assertMoney(string $a, string $b, string $label): void
    {
        $this->assertTrue(bccomp($a, $b, 4) === 0, $label . ' — attendu ' . $b . ', obtenu ' . $a);
    }

    /** §9 : indicateurs cohérents — remboursement en revenus, virement exclu, non catégorisés comptés. */
    public function test_stats_coherence(): void
    {
        [$user, $h, $pos, $autre] = $this->foyer();
        $this->tx($user, $h->id, ['type' => 'revenu', 'amount' => 100, 'account_id' => $pos->id, 'description' => 'E2E TEST Salaire', 'category' => 'E2E.TEST Salaires']);
        $this->tx($user, $h->id, ['type' => 'remboursement', 'amount' => 50, 'account_id' => $pos->id, 'description' => 'E2E TEST Remboursement', 'category' => 'E2E.TEST Rembs']);
        $this->tx($user, $h->id, ['type' => 'depense', 'amount' => 30, 'account_id' => $pos->id, 'description' => 'E2E TEST Courses', 'category' => 'E2E.TEST Courses']);
        $this->tx($user, $h->id, ['type' => 'depense', 'amount' => 20, 'account_id' => $pos->id, 'description' => 'E2E TEST Divers sans categorie']); // non catégorisée
        $this->tx($user, $h->id, ['type' => 'virement', 'amount' => 200, 'account_id' => $pos->id, 'account_id_to' => $autre->id, 'description' => 'E2E TEST Virement interne', 'category' => 'E2E.TEST Virement']);

        $stats = $this->actingAs($user)->withHeader('X-Household-Id', $h->id)
            ->getJson('/api/transactions/stats')->assertStatus(200)->json('data');

        $this->assertSame(5, $stats['total'], '5 transactions (virement compris dans le total)');
        $this->assertMoney((string) $stats['income'], '150', 'revenus = salaire 100 + remboursement 50 (§9 convention)');
        $this->assertMoney((string) $stats['expense'], '50', 'dépenses = 30 + 20 (virement EXCLU)');
        $this->assertMoney((string) $stats['net'], '100', 'net = revenus − dépenses');
        $this->assertSame(1, $stats['uncategorized_count'], '1 transaction non catégorisée (§9)');

        // Dépenses par catégorie : Courses 30 + bucket (non catégorisé) 20.
        $courses = collect($stats['expenses_by_category'])->firstWhere('category', 'E2E.TEST Courses');
        $this->assertNotNull($courses, 'entrée « Expenses par catégorie » présente pour E2E.TEST Courses — reçu: ' . json_encode($stats['expenses_by_category']));
        $this->assertTrue(bccomp((string) ($courses['total'] ?? '-1'), '30', 4) === 0, 'dépenses Courses = 30 (reçu: ' . json_encode($courses) . ')');
    }

    /** §9 + filtres : les indicateurs évoluent selon la période/type filtrés. */
    public function test_stats_respects_filters(): void
    {
        [$user, $h, $pos] = $this->foyer();
        // Un revenu ce mois + un revenu d'un mois précédent (filtrable par from/to).
        $this->tx($user, $h->id, ['type' => 'revenu', 'amount' => 100, 'account_id' => $pos->id, 'description' => 'E2E TEST CeMois', 'category' => 'A']);
        $prev = Carbon::today()->copy()->subMonth()->toDateString();
        $this->actingAs($user)->withHeader('X-Household-Id', $h->id)
            ->postJson('/api/transactions', ['type' => 'revenu', 'amount' => 900, 'account_id' => $pos->id, 'description' => 'E2E TEST MoisPrecedent', 'category' => 'A', 'entry_date' => $prev])->assertStatus(201);

        // Filtré sur le mois courant uniquement (from = début du mois) → 1 revenu de 100.
        $from = Carbon::today()->startOfMonth()->toDateString();
        $stats = $this->actingAs($user)->withHeader('X-Household-Id', $h->id)
            ->getJson('/api/transactions/stats?from=' . $from)->assertStatus(200)->json('data');

        $this->assertSame(1, $stats['total'], '1 transaction dans le mois courant');
        $this->assertMoney((string) $stats['income'], '100', 'revenus du mois courant = 100 (900 exclu)');
    }

    /** §5 : recherche par libellé + filtre type + montant min/max + pagination. */
    public function test_index_search_filter_sort_pagination(): void
    {
        [$user, $h, $pos] = $this->foyer();
        $this->tx($user, $h->id, ['type' => 'revenu', 'amount' => 100, 'account_id' => $pos->id, 'description' => 'E2E TEST Salaire mois', 'category' => 'Salaires']);
        $this->tx($user, $h->id, ['type' => 'depense', 'amount' => 300, 'account_id' => $pos->id, 'description' => 'E2E TEST Loyer appartement', 'category' => 'Logement']);
        $this->tx($user, $h->id, ['type' => 'depense', 'amount' => 50, 'account_id' => $pos->id, 'description' => 'E2E TEST Courses alimentaires', 'category' => 'Courses']);

        // Recherche « loyer » → 1 résultat.
        $search = $this->actingAs($user)->withHeader('X-Household-Id', $h->id)
            ->getJson('/api/transactions?search=loyer')->assertStatus(200)->json('data');
        $this->assertCount(1, $search, 'recherche libellé « loyer »');

        // Filtre type=depense + montant min 100 → uniquement Loyer (300), pas Courses (50).
        $filtre = $this->actingAs($user)->withHeader('X-Household-Id', $h->id)
            ->getJson('/api/transactions?type=depense&amount_min=100')->assertStatus(200)->json('data');
        $this->assertCount(1, $filtre, 'type depense + montant min 100');
        $this->assertSame('E2E TEST Loyer appartement', $filtre[0]['description']);

        // Tri par montant décroissant → premier = plus gros montant.
        $trie = $this->actingAs($user)->withHeader('X-Household-Id', $h->id)
            ->getJson('/api/transactions?sort=amount&dir=desc')->assertStatus(200)->json('data');
        $montants = array_map(fn ($t) => (float) $t['amount'], $trie);
        $sorted = $montants;
        rsort($sorted);
        $this->assertSame($sorted, $montants, 'tri par montant décroissant respecté');

        // Pagination → meta cohérent + page bornée.
        $page = $this->actingAs($user)->withHeader('X-Household-Id', $h->id)
            ->getJson('/api/transactions?per_page=2&page=1')->assertStatus(200)->json();
        $this->assertSame(3, $page['meta']['total'], 'meta.total = 3');
        $this->assertCount(2, $page['data'], 'page 1 bornée à 2 éléments');
    }

    /** Isolation : les filtres/indicateurs n'exposent jamais les transactions d'un autre foyer. */
    public function test_isolation(): void
    {
        [$user, $hA, $posA] = $this->foyer();
        $hB = Household::create(['name' => 'E2E TEST Foyer TxQuery B']);
        HouseholdMember::create(['household_id' => $hB->id, 'user_id' => $user->id, 'role' => 'owner']);
        $posB = Account::create(['household_id' => $hB->id, 'name' => 'E2E TEST Compte B', 'type' => 'courant', 'currency' => 'EUR', 'initial_balance' => 0]);
        $this->tx($user, $hB->id, ['type' => 'revenu', 'amount' => 777, 'account_id' => $posB->id, 'description' => 'E2E TEST Foyer B secret', 'category' => 'B']);

        $listeA = $this->actingAs($user)->withHeader('X-Household-Id', $hA->id)
            ->getJson('/api/transactions?search=secret')->assertStatus(200)->json('data');
        $this->assertCount(0, $listeA, 'recherche inter-foyers : aucune fuite');

        $statsB = $this->actingAs($user)->withHeader('X-Household-Id', $hB->id)
            ->getJson('/api/transactions/stats')->assertStatus(200)->json('data');
        $this->assertMoney((string) $statsB['income'], '777', 'stats du foyer B isolées');
    }
}