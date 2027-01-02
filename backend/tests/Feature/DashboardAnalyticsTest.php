<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Savings\Models\SavingsContribution;
use App\Modules\Savings\Models\SavingsGoal;
use App\Modules\Transactions\Models\Transaction;
use App\Modules\Workspaces\Models\Household;
use App\Modules\Workspaces\Models\HouseholdMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * [E2E TEST] Endpoint d'analytique du dashboard : fiabilité des calculs sur données RÉELLES,
 * virements internes EXCLU des revenus/dépenses, filtres (période/compte/catégorie/type),
 * isolation foyer, épargne progressions, alertes. Montants vérifiés en bccomp.
 */
class DashboardAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    private function contexte(): array
    {
        $user = User::factory()->create(['email' => 'e2e-dash@nexus.local', 'name' => 'E2E TEST dash']);
        $household = Household::create(['name' => 'E2E TEST Foyer Dash']);
        HouseholdMember::create([
            'household_id' => $household->id, 'user_id' => $user->id, 'role' => 'owner',
        ]);

        $courant = Account::create([
            'household_id' => $household->id, 'name' => 'E2E TEST Compte Courant',
            'type' => 'courant', 'currency' => 'EUR', 'initial_balance' => 1000,
        ]);
        $epargne = Account::create([
            'household_id' => $household->id, 'name' => 'E2E TEST Compte Épargne',
            'type' => 'epargne', 'currency' => 'EUR', 'initial_balance' => 500,
        ]);

        return [$user, $household, $courant, $epargne];
    }


    private function createTx(User $user, string $householdId, array $body): string
    {
        return $this->actingAs($user)->withHeader('X-Household-Id', $householdId)
            ->postJson('/api/transactions', $body)->assertStatus(201)->json('data.id');
    }

    private function fetchAnalytics(string $householdId, User $user, string $query = ''): array
    {
        $res = $this->actingAs($user)->withHeader('X-Household-Id', $householdId)
            ->getJson('/api/dashboard/analytics' . $query)->assertStatus(200);
        return $res->json('data');
    }

    private function assertMoney(string $a, string $b): void
    {
        $this->assertTrue(bccomp($a, $b, 4) === 0, "attendu $b, obtenu $a");
    }

    /** [E2E TEST] KPIs : solde total = somme des soldes ; revenus/dépenses du mois corrects. */
    public function test_kpis_sur_donnees_reelles(): void
    {
        [$user, $household, $courant] = $this->contexte();

        $thisMonth = Carbon::today()->toDateString();
        // Via l'API (flux réel) : chaque transaction génère son écriture comptable équilibrée,
        // donc le solde total l'intègre — c'est exactement le comportement vérifié ici.
        $this->createTx($user, $household->id, [
            'type' => 'revenu', 'amount' => 3000, 'account_id' => $courant->id,
            'entry_date' => $thisMonth, 'description' => 'E2E TEST Salaire',
        ]);
        $this->createTx($user, $household->id, [
            'type' => 'depense', 'amount' => 1200, 'account_id' => $courant->id,
            'entry_date' => $thisMonth, 'description' => 'E2E TEST Loyer', 'category' => 'Logement',
        ]);

        $data = $this->fetchAnalytics($household->id, $user);

        // Solde total = 1000 (courant initial) + 3000 (revenu) − 1200 (dépense) + 500 (épargne initial).
        $this->assertMoney((string) $data['kpis']['total_balance'], '3300');
        $this->assertMoney((string) $data['kpis']['income_this_month'], '3000');
        $this->assertMoney((string) $data['kpis']['expense_this_month'], '1200');
        $this->assertMoney((string) $data['kpis']['net_this_month'], '1800');
        $this->assertSame(2, $data['kpis']['transactions_count_month']);
    }

    /** [E2E TEST] Virement interne EXCLU des revenus/dépenses (ne fausse pas les stats). */
    public function test_virement_interne_exclu_des_flux(): void
    {
        [$user, $household, $courant, $epargne] = $this->contexte();

        $this->createTx($user, $household->id, [
            'type' => 'virement', 'amount' => 800, 'account_id' => $courant->id, 'account_id_to' => $epargne->id,
            'entry_date' => Carbon::today()->toDateString(), 'description' => 'E2E TEST Virement interne',
        ]);

        $data = $this->fetchAnalytics($household->id, $user);

        // Le virement ne doit apparaître ni en revenu ni en dépense.
        $this->assertMoney((string) $data['kpis']['income_this_month'], '0');
        $this->assertMoney((string) $data['kpis']['expense_this_month'], '0');
        // Virement NETRE pour le résultat (règle absolue) : la somme des soldes ne bouge pas,
        // seul le solde se déplace entre les comptes (débit destination / crédit source).
        $this->assertMoney((string) $data['kpis']['total_balance'], '1500'); // 1000 + 500 inchangés

        // Le déplacement est bien tracé : le compte source a diminué, la destination a augmenté.
        $evolution = $data['balance_evolution'];
        $this->assertCount(2, $evolution);
        $soldeCourant = null;
        $soldeEpargne = null;
        foreach ($evolution as $serie) {
            $dernier = end($serie['points']);
            if ($serie['account_id'] === $courant->id) {
                $soldeCourant = (string) $dernier['balance'];
            } elseif ($serie['account_id'] === $epargne->id) {
                $soldeEpargne = (string) $dernier['balance'];
            }
        }
        $this->assertMoney((string) $soldeCourant, '200');  // 1000 − 800
        $this->assertMoney((string) $soldeEpargne, '1300'); // 500 + 800
    }

    /** [E2E TEST] Répartition des dépenses par catégorie : totaux et pourcentages exacts. */
    public function test_repartition_depenses_par_categorie(): void
    {
        [$user, $household, $courant] = $this->contexte();
        $d = Carbon::today()->toDateString();

        Transaction::create(['household_id' => $household->id, 'account_id' => $courant->id, 'type' => 'depense', 'amount' => 600, 'entry_date' => $d, 'category' => 'Courses']);
        Transaction::create(['household_id' => $household->id, 'account_id' => $courant->id, 'type' => 'depense', 'amount' => 400, 'entry_date' => $d, 'category' => 'Transport']);

        $data = $this->fetchAnalytics($household->id, $user);
        $cats = $data['expense_by_category'];

        $this->assertCount(2, $cats);
        $this->assertSame('Courses', $cats[0]['category']); // tri décroissant
        $this->assertMoney((string) $cats[0]['total'], '600');
        $this->assertMoney((string) $cats[1]['total'], '400');
        // 600+400 = 1000 → 60 % et 40 %.
        $this->assertSame('60.0', $cats[0]['percent']);
        $this->assertSame('40.0', $cats[1]['percent']);
    }

    /** [E2E TEST] Filtre par compte : seules les transactions du compte filtrent les KPIs. */
    public function test_filtre_par_compte(): void
    {
        [$user, $household, $courant, $epargne] = $this->contexte();
        $d = Carbon::today()->toDateString();

        Transaction::create(['household_id' => $household->id, 'account_id' => $courant->id, 'type' => 'revenu', 'amount' => 900, 'entry_date' => $d]);
        Transaction::create(['household_id' => $household->id, 'account_id' => $epargne->id, 'type' => 'revenu', 'amount' => 100, 'entry_date' => $d]);

        $sansFiltre = $this->fetchAnalytics($household->id, $user);
        $this->assertMoney((string) $sansFiltre['kpis']['income_this_month'], '1000');

        $avecFiltre = $this->fetchAnalytics($household->id, $user, '?account_id=' . $courant->id);
        $this->assertMoney((string) $avecFiltre['kpis']['income_this_month'], '900');
    }

    /** [E2E TEST] Progression de l'épargne : dépôts/retraits mensuels + cumul. */
    public function test_progression_epargne(): void
    {
        [$user, $household, $courant] = $this->contexte();

        $goal = SavingsGoal::create([
            'household_id' => $household->id, 'name' => 'E2E TEST Projet', 'target_amount' => 5000, 'status' => 'active',
        ]);

        $moisPrecedent = Carbon::today()->subMonth()->toDateString();
        SavingsContribution::create(['savings_goal_id' => $goal->id, 'type' => 'deposit', 'amount' => 300, 'contribution_date' => $moisPrecedent]);
        SavingsContribution::create(['savings_goal_id' => $goal->id, 'type' => 'deposit', 'amount' => 200, 'contribution_date' => Carbon::today()->toDateString()]);
        SavingsContribution::create(['savings_goal_id' => $goal->id, 'type' => 'withdrawal', 'amount' => 50, 'contribution_date' => Carbon::today()->toDateString()]);

        $data = $this->fetchAnalytics($household->id, $user, '?months=2');
        $points = $data['savings_progress'];

        // Deux points mensuels ; cumul final = 300 + 200 − 50 = 450.
        $this->assertCount(2, $points);
        $dernier = end($points);
        $this->assertMoney((string) $dernier['cumulative'], '450');
    }

    /** [E2E TEST] Prévisions distinguées du réel : bloc marqué is_forecast avec hypothèses. */
    public function test_previsions_marquees_comme_telles(): void
    {
        [$user, $household] = $this->contexte();

        $data = $this->fetchAnalytics($household->id, $user);

        $this->assertArrayHasKey('forecasts', $data);
        $this->assertTrue($data['forecasts']['is_forecast']); // marquage explicite : jamais confondu avec du réel
        $this->assertArrayHasKey('projections', $data['forecasts']);
        $this->assertNotEmpty($data['forecasts']['projections']);
    }

    /** [E2E TEST] Isolation foyer : le payload ne contient que les données du foyer demandé. */
    public function test_isolation_foyer(): void
    {
        [$user, $foyerA, $compteA] = $this->contexte();

        Transaction::create(['household_id' => $foyerA->id, 'account_id' => $compteA->id, 'type' => 'revenu', 'amount' => 777, 'entry_date' => Carbon::today()->toDateString()]);

        $foyerB = Household::create(['name' => 'E2E TEST Foyer B Dash']);
        HouseholdMember::create(['household_id' => $foyerB->id, 'user_id' => $user->id, 'role' => 'owner']);

        $dataB = $this->fetchAnalytics($foyerB->id, $user);
        // Le foyer B est vide : revenu du foyer A invisible.
        $this->assertMoney((string) $dataB['kpis']['income_this_month'], '0');
        $this->assertMoney((string) $dataB['kpis']['total_balance'], '0');

        $dataA = $this->fetchAnalytics($foyerA->id, $user);
        $this->assertMoney((string) $dataA['kpis']['income_this_month'], '777');
    }
}