<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Savings\Models\SavingsContribution;
use App\Modules\Savings\Models\SavingsGoal;
use App\Modules\Workspaces\Models\Household;
use App\Modules\Workspaces\Models\HouseholdMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * [E2E TEST] Suite « Rapports & Exports » : calculs (§1), filtres + comparaison de périodes (§3),
 * cohérence rapports ↔ Dashboard (§7), historique CRUD (§6), exports CSV/XLSX/PDF + filtres (§4/§5).
 * Données RÉELLES préfixées E2E.TEST, virements EXCLU des flux, montants vérifiés en bccomp.
 */
class ReportsSuiteTest extends TestCase
{
    use RefreshDatabase;

    private function foyer(): array
    {
        $user = User::factory()->create(['email' => 'e2e-suite@nexus.local', 'name' => 'E2E TEST suite']);
        $household = Household::create(['name' => 'E2E TEST Foyer Suite']);
        HouseholdMember::create([
            'household_id' => $household->id, 'user_id' => $user->id, 'role' => 'owner',
        ]);
        $acc1 = Account::create([
            'household_id' => $household->id, 'name' => 'E2E TEST Compte Suite 1',
            'type' => 'courant', 'currency' => 'EUR', 'initial_balance' => 0,
        ]);
        $acc2 = Account::create([
            'household_id' => $household->id, 'name' => 'E2E TEST Compte Suite 2',
            'type' => 'epargne', 'currency' => 'EUR', 'initial_balance' => 0,
        ]);

        return [$user, $household, $acc1, $acc2];
    }

    /** Création d'une transaction via l'API (flux réel → écriture comptable équilibrée). */
    private function tx(User $user, string $householdId, array $body): void
    {
        $this->actingAs($user)
            ->withHeader('X-Household-Id', $householdId)
            ->postJson('/api/transactions', $body)->assertStatus(201);
    }

    private function reportGet(string $uri, User $user, string $householdId): array
    {
        return $this->actingAs($user)
            ->withHeader('X-Household-Id', $householdId)
            ->getJson($uri)->assertStatus(200)->json('data');
    }

    private function assertMoney(string $a, string $b, string $msg = ''): void
    {
        $this->assertTrue(bccomp($a, $b, 4) === 0, ($msg !== '' ? $msg . ' — ' : '') . "attendu $b, obtenu $a");
    }

    // ==================================================================
    //  §1 Bilan mensuel + §7 règles (virement exclu).
    // ==================================================================

    public function test_monthly_report_totals_exclude_transfers(): void
    {
        [$user, $h, $acc1, $acc2] = $this->foyer();

        $this->tx($user, $h->id, ['type' => 'revenu', 'amount' => 2500.75, 'account_id' => $acc1->id, 'entry_date' => '2027-01-05']);
        $this->tx($user, $h->id, ['type' => 'depense', 'amount' => 120.30, 'account_id' => $acc1->id, 'entry_date' => '2027-01-06', 'category' => 'E2E TEST Alim']);
        $this->tx($user, $h->id, ['type' => 'depense', 'amount' => 80.00, 'account_id' => $acc1->id, 'entry_date' => '2027-01-10']);
        // Virement 500 : jamais compté dans revenus/dépenses/net.
        $this->tx($user, $h->id, ['type' => 'virement', 'amount' => 500, 'account_id' => $acc1->id, 'account_id_to' => $acc2->id, 'entry_date' => '2027-01-15']);

        $data = $this->reportGet('/api/reports/monthly?from=2027-01-01&to=2027-01-31', $user, $h->id);

        $this->assertMoney((string) $data['current']['income'], '2500.7500', 'revenus');
        $this->assertMoney((string) $data['current']['expense'], '200.3000', 'dépenses');
        $this->assertMoney((string) $data['current']['net'], '2300.4500', 'net (virement exclu)');
        $this->assertSame(1, $data['current']['transfers'], 'le virement est tracké à part');
    }

    // ==================================================================
    //  §1 Bilan annuel : moyennes + épargne réalisée + années précédentes.
    // ==================================================================

    public function test_yearly_report_averages_and_savings(): void
    {
        [$user, $h, $acc1] = $this->foyer();

        $this->tx($user, $h->id, ['type' => 'revenu', 'amount' => 12000, 'account_id' => $acc1->id, 'entry_date' => '2027-06-05']);
        $this->tx($user, $h->id, ['type' => 'depense', 'amount' => 2400, 'account_id' => $acc1->id, 'entry_date' => '2027-06-10']);

        // Épargne réalisée 2027 : dépôt 300 (réel via contributions).
        $goal = SavingsGoal::create(['household_id' => $h->id, 'name' => 'E2E TEST Objectif Suite', 'target_amount' => 5000, 'status' => 'active']);
        SavingsContribution::create(['savings_goal_id' => $goal->id, 'type' => 'deposit', 'amount' => 300, 'contribution_date' => '2027-06-15']);

        $data = $this->reportGet('/api/reports/yearly?year=2027', $user, $h->id);

        $this->assertMoney((string) $data['income'], '12000.0000', 'revenus année');
        $this->assertMoney((string) $data['expense'], '2400.0000', 'dépenses année');
        $this->assertMoney((string) $data['savings_realized'], '300.0000', 'épargne réalisée');
        // Moyenne mensuelle = revenu / 12.
        $this->assertMoney((string) $data['avg_monthly_income'], '1000.0000', 'moyenne mensuelle revenus');
        $this->assertCount(3, $data['previous_years'], 'comparaison sur 3 années précédentes');
    }

    // ==================================================================
    //  §1 Rapport par catégorie : classement + % (somme = 100 %) + « Sans catégorie ».
    // ==================================================================

    public function test_category_report_ranking_and_percent(): void
    {
        [$user, $h, $acc1] = $this->foyer();

        $this->tx($user, $h->id, ['type' => 'depense', 'amount' => 100, 'account_id' => $acc1->id, 'entry_date' => '2027-01-06', 'category' => 'E2E TEST Alim']);
        $this->tx($user, $h->id, ['type' => 'depense', 'amount' => 60, 'account_id' => $acc1->id, 'entry_date' => '2027-01-07']); // sans catégorie

        $data = $this->reportGet('/api/reports/category?from=2027-01-01&to=2027-01-31', $user, $h->id);

        $cats = collect($data['categories'])->pluck('category')->all();
        $this->assertContains('Sans catégorie', $cats, 'classement à 100 % : ligne « Sans catégorie » incluse');
        $this->assertSame('E2E TEST Alim', $data['categories'][0]['category'], 'classement décroissant : le plus coûteux d\'abord');

        // Somme des totaux = 160 (100 % du classement) ; percentages 62.5 / 37.5.
        $sum = '0';
        foreach ($data['categories'] as $row) {
            $sum = bcadd($sum, $row['total'], 4);
        }
        $this->assertMoney($sum, '160.0000');
        $this->assertSame('62.5', $data['categories'][0]['percent']);
        $this->assertSame('37.5', $data['categories'][1]['percent']);
    }

    // ==================================================================
    //  §1 Rapport des revenus : répartition par source + % + série mensuelle.
    // ==================================================================

    public function test_income_report_breakdown(): void
    {
        [$user, $h, $acc1] = $this->foyer();

        $this->tx($user, $h->id, ['type' => 'revenu', 'amount' => 900, 'account_id' => $acc1->id, 'entry_date' => '2027-01-05', 'category' => 'E2E TEST Salaire']);
        $this->tx($user, $h->id, ['type' => 'revenu', 'amount' => 300, 'account_id' => $acc1->id, 'entry_date' => '2027-01-20', 'category' => 'E2E TEST Freelance']);

        $data = $this->reportGet('/api/reports/income?from=2027-01-01&to=2027-01-31', $user, $h->id);

        $this->assertMoney((string) $data['total_all'], '1200.0000');
        $this->assertSame('E2E TEST Salaire', $data['sources'][0]['category']); // 900 > 300
        $this->assertSame('75.0', $data['sources'][0]['percent']);
        $this->assertCount(1, $data['monthly_series'], 'un point mensuel sur janvier');
    }

    // ==================================================================
    //  §3 Filtres : catégorie + compte restreignent les totaux.
    // ==================================================================

    public function test_filters_by_category_and_account(): void
    {
        [$user, $h, $acc1, $acc2] = $this->foyer();

        $this->tx($user, $h->id, ['type' => 'depense', 'amount' => 100, 'account_id' => $acc1->id, 'entry_date' => '2027-01-06', 'category' => 'E2E TEST Alim']);
        $this->tx($user, $h->id, ['type' => 'depense', 'amount' => 200, 'account_id' => $acc2->id, 'entry_date' => '2027-01-08', 'category' => 'E2E TEST Transport']);

        // Filtre catégorie → seulement Alim (100).
        $parCategorie = $this->reportGet('/api/reports/monthly?from=2027-01-01&to=2027-01-31&category=E2E%20TEST%20Alim', $user, $h->id);
        $this->assertMoney((string) $parCategorie['current']['expense'], '100.0000', 'filtre catégorie');

        // Filtre compte (acc2) → seulement 200.
        $parCompte = $this->reportGet('/api/reports/monthly?from=2027-01-01&to=2027-01-31&account_id=' . $acc2->id, $user, $h->id);
        $this->assertMoney((string) $parCompte['current']['expense'], '200.0000', 'filtre compte');

        // Sans filtre → 300.
        $sansFiltre = $this->reportGet('/api/reports/monthly?from=2027-01-01&to=2027-01-31', $user, $h->id);
        $this->assertMoney((string) $sansFiltre['current']['expense'], '300.0000');
    }

    // ==================================================================
    //  §3 Comparaison de deux périodes + écart.
    // ==================================================================

    public function test_comparison_two_periods(): void
    {
        [$user, $h, $acc1] = $this->foyer();

        $this->tx($user, $h->id, ['type' => 'revenu', 'amount' => 500, 'account_id' => $acc1->id, 'entry_date' => '2027-01-05']); // période A
        $this->tx($user, $h->id, ['type' => 'revenu', 'amount' => 400, 'account_id' => $acc1->id, 'entry_date' => '2026-12-05']); // période B

        $data = $this->reportGet('/api/reports/comparison?from=2027-01-01&to=2027-01-31&compare_from=2026-12-01&compare_to=2026-12-31', $user, $h->id);

        $this->assertMoney((string) $data['a']['income'], '500.0000', 'période A');
        $this->assertMoney((string) $data['b']['income'], '400.0000', 'période B');
        // Écart A vs B = (500−400)/400 = +25.0 %.
        $this->assertSame('25.0', $data['delta']['income']);
    }

    // ==================================================================
    //  §7 Cohérence : les totaux du rapport == ceux du Dashboard (même mois courant).
    // ==================================================================

    public function test_reports_match_dashboard(): void
    {
        [$user, $h, $acc1] = $this->foyer();

        $today = Carbon::today()->toDateString();
        $this->tx($user, $h->id, ['type' => 'revenu', 'amount' => 1000, 'account_id' => $acc1->id, 'entry_date' => $today]);
        $this->tx($user, $h->id, ['type' => 'depense', 'amount' => 400, 'account_id' => $acc1->id, 'entry_date' => $today]);

        $monthly = $this->reportGet('/api/reports/monthly?preset=month', $user, $h->id);
        $dashboard = $this->reportGet('/api/dashboard/analytics', $user, $h->id);

        // Mêmes règles → mêmes montants (revenus / dépenses / net) entre rapport et dashboard.
        $this->assertMoney((string) $monthly['current']['income'], (string) $dashboard['kpis']['income_this_month'], 'revenus cohérents');
        $this->assertMoney((string) $monthly['current']['expense'], (string) $dashboard['kpis']['expense_this_month'], 'dépenses cohérentes');
        $this->assertMoney((string) $monthly['current']['net'], (string) $dashboard['kpis']['net_this_month'], 'net cohérent');
    }

    // ==================================================================
    //  §6 Historique : store / index / show / destroy (soft) + isolation + garde UUID.
    // ==================================================================

    public function test_history_crud_and_isolation(): void
    {
        [$user, $h] = $this->foyer();

        // Enregistre un rapport généré.
        $created = $this->actingAs($user)->withHeader('X-Household-Id', $h->id)
            ->postJson('/api/reports/history', [
                'title' => 'E2E TEST Bilan mensuel janvier', 'kind' => 'monthly',
                'period_from' => '2027-01-01', 'period_to' => '2027-01-31', 'format' => 'csv', 'filters' => [],
            ])->assertStatus(201)->json('data');
        $id = $created['id'];

        // Index le liste avec date de création + période.
        $index = $this->reportGet('/api/reports/history', $user, $h->id);
        $this->assertCount(1, $index);
        $this->assertSame('E2E TEST Bilan mensuel janvier', $index[0]['title']);
        $this->assertArrayHasKey('created_at', $index[0]);

        // Show : métadonnées + filtres pour re-téléchargement.
        $show = $this->reportGet('/api/reports/history/' . $id, $user, $h->id);
        $this->assertSame('E2E TEST Bilan mensuel janvier', $show['title']);

        // Garde UUID → 422 (jamais 500) sur identifiant non-uuid.
        $this->actingAs($user)->withHeader('X-Household-Id', $h->id)
            ->getJson('/api/reports/history/pas-un-uuid')->assertStatus(422);

        // Isolation : un autre foyer ne voit pas cet historique.
        $autre = User::factory()->create(['email' => 'e2e-suite-autre@nexus.local']);
        $autreFoyer = Household::create(['name' => 'E2E TEST Foyer Suite Autre']);
        HouseholdMember::create(['household_id' => $autreFoyer->id, 'user_id' => $autre->id, 'role' => 'owner']);
        $indexAutre = $this->reportGet('/api/reports/history', $autre, $autreFoyer->id);
        $this->assertCount(0, $indexAutre, 'historique d\'un foyer invisible pour un autre');

        // Destroy (soft) → l'index ne le contient plus.
        $this->actingAs($user)->withHeader('X-Household-Id', $h->id)
            ->deleteJson('/api/reports/history/' . $id)->assertStatus(200);
        $apres = $this->reportGet('/api/reports/history', $user, $h->id);
        $this->assertCount(0, $apres);
    }

    // ==================================================================
    //  §5 Export transactions : le filtre catégorie ne ramène que les lignes demandées.
    // ==================================================================

    public function test_transaction_export_respects_category_filter(): void
    {
        [$user, $h, $acc1] = $this->foyer();

        $this->tx($user, $h->id, ['type' => 'revenu', 'amount' => 2500, 'account_id' => $acc1->id, 'entry_date' => '2027-01-05', 'description' => 'Salaire E2E TEST SUITE', 'category' => 'E2E TEST Salaires']);
        $this->tx($user, $h->id, ['type' => 'depense', 'amount' => 85, 'account_id' => $acc1->id, 'entry_date' => '2027-01-06', 'description' => 'Courses E2E TEST SUITE', 'category' => 'E2E TEST Alim']);

        $csv = $this->actingAs($user)->withHeader('X-Household-Id', $h->id)
            ->get('/api/exports/transactions?format=csv&from=2027-01-01&to=2027-01-31&category=E2E%20TEST%20Alim')->assertStatus(200)->getContent();

        $this->assertStringContainsString('Courses E2E TEST SUITE', $csv);
        $this->assertStringNotContainsString('Salaire E2E TEST SUITE', $csv, 'filtre catégorie : les autres lignes sont exclues');
    }

    // ==================================================================
    //  §4 Export des RAPPORTS : structures CSV / XLSX / PDF + isolation.
    // ==================================================================

    public function test_report_export_structures(): void
    {
        [$user, $h, $acc1] = $this->foyer();
        $this->tx($user, $h->id, ['type' => 'revenu', 'amount' => 1000, 'account_id' => $acc1->id, 'entry_date' => '2027-01-05']);
        $this->tx($user, $h->id, ['type' => 'depense', 'amount' => 400, 'account_id' => $acc1->id, 'entry_date' => '2027-01-06', 'category' => 'E2E TEST Alim']);

        // CSV : BOM + ';' + en-têtes réels.
        $csv = $this->actingAs($user)->withHeader('X-Household-Id', $h->id)
            ->get('/api/exports/reports?kind=monthly&format=csv&from=2027-01-01&to=2027-01-31')->assertStatus(200)->getContent();
        $this->assertStringStartsWith("\u{FEFF}", $csv, 'BOM UTF-8 attendu');
        $this->assertStringContainsString('Revenus', $csv);
        $this->assertStringContainsString('Dépenses', $csv);

        // XLSX : archive ZIP valide (PK) avec la sheet.
        $xlsx = $this->actingAs($user)->withHeader('X-Household-Id', $h->id)
            ->get('/api/exports/reports?kind=category&format=xlsx&from=2027-01-01&to=2027-01-31')->assertStatus(200)->getContent();
        $this->assertStringStartsWith('PK', substr($xlsx, 0, 2), 'XLSX = archive ZIP');
        $tmp = tempnam(sys_get_temp_dir(), 'rx_');
        file_put_contents($tmp, $xlsx);
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($tmp) === true);
        $this->assertNotFalse($zip->getFromName('xl/worksheets/sheet1.xml'));
        $zip->close();
        unlink($tmp);

        // PDF : structure valide (%PDF- + %%EOF), rendu non vide.
        $pdf = $this->actingAs($user)->withHeader('X-Household-Id', $h->id)
            ->get('/api/exports/reports?kind=monthly&format=pdf&from=2027-01-01&to=2027-01-31')->assertStatus(200)->getContent();
        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertStringContainsString('%%EOF', $pdf);
        $this->assertGreaterThan(15000, strlen($pdf), 'PDF trop petit (rendu manquant ?)');
    }

    public function test_report_export_isolation(): void
    {
        [$user, $h, $acc1] = $this->foyer();
        $this->tx($user, $h->id, ['type' => 'revenu', 'amount' => 1000, 'account_id' => $acc1->id, 'entry_date' => '2027-01-05']);

        // Autre foyer avec un montant unique visible.
        $autre = User::factory()->create(['email' => 'e2e-suite-exp@nexus.local']);
        $autreFoyer = Household::create(['name' => 'E2E TEST Foyer Suite Exp']);
        HouseholdMember::create(['household_id' => $autreFoyer->id, 'user_id' => $autre->id, 'role' => 'owner']);
        $autreAcc = Account::create(['household_id' => $autreFoyer->id, 'name' => 'E2E TEST Compte Exp', 'type' => 'courant', 'currency' => 'EUR', 'initial_balance' => 0]);
        $this->tx($autre, $autreFoyer->id, ['type' => 'revenu', 'amount' => 7777, 'account_id' => $autreAcc->id, 'entry_date' => '2027-01-15']);

        $csv = $this->actingAs($user)->withHeader('X-Household-Id', $h->id)
            ->get('/api/exports/reports?kind=monthly&format=csv&from=2027-01-01&to=2027-01-31')->assertStatus(200)->getContent();

        $this->assertStringNotContainsString('7777', $csv, 'fuite inter-foyers dans l\'export de rapport !');
    }
}