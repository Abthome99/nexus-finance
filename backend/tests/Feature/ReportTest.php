<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Workspaces\Models\Household;
use App\Modules\Workspaces\Models\HouseholdMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use RefreshDatabase;

    private function foyer(): array
    {
        $user = User::factory()->create(['email' => 'e2e-rapport@nexus.local', 'name' => 'E2E TEST rapport']);
        $household = Household::create(['name' => 'E2E TEST Foyer Rapport']);
        HouseholdMember::create([
            'household_id' => $household->id, 'user_id' => $user->id, 'role' => 'owner',
        ]);
        $account = Account::create([
            'household_id' => $household->id, 'name' => 'E2E TEST Compte Rapport',
            'type' => 'courant', 'currency' => 'EUR', 'initial_balance' => 0,
        ]);

        return [$user, $household, $account];
    }

    /** [E2E TEST] Totaux exacts : revenus, dépenses, net — virements EXCLU (règle absolue). */
    public function test_summary_totals_exclude_transfers(): void
    {
        [$user, $household, $account] = $this->foyer();

        foreach ([
            ['revenu', 2500.75, '2027-01-05', null],
            ['depense', 120.30, '2027-01-06', 'E2E TEST Alim'],
            ['depense', 80.00, '2027-01-10', null], // sans catégorie
        ] as [$type, $montant, $date, $cat]) {
            $this->actingAs($user)
                ->withHeader('X-Household-Id', $household->id)
                ->postJson('/api/transactions', [
                    'type' => $type, 'amount' => $montant, 'account_id' => $account->id,
                    'entry_date' => $date, 'category' => $cat,
                ])->assertStatus(201);
        }

        // Virement de 500 : ne doit JAMAIS compter dans revenus/dépenses/net.
        $autre = Account::create([
            'household_id' => $household->id, 'name' => 'E2E TEST Compte Bis Rapport',
            'type' => 'epargne', 'currency' => 'EUR', 'initial_balance' => 0,
        ]);
        $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->postJson('/api/transactions', [
                'type' => 'virement', 'amount' => 500, 'account_id' => $account->id,
                'account_id_to' => $autre->id, 'entry_date' => '2027-01-15',
            ])->assertStatus(201);

        $report = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->getJson('/api/reports/summary?from=2027-01-01&to=2027-01-31')->json('data');

        $this->assertTrue(bccomp((string) $report['totals']['income'], '2500.7500', 4) === 0,
            'Revenus attendus 2500.75, obtenus '.$report['totals']['income']);
        $this->assertTrue(bccomp((string) $report['totals']['expense'], '200.3000', 4) === 0,
            'Dépenses attendues 200.30, obtenues '.$report['totals']['expense']);
        // Net = revenus − dépenses (virement exclu).
        $this->assertTrue(bccomp((string) $report['totals']['net'], '2300.4500', 4) === 0);
    }

    /** [E2E TEST] Classement à 100 % : la ligne « Sans catégorie » est incluse (leçon du projet). */
    public function test_top_categories_include_uncategorized(): void
    {
        [$user, $household, $account] = $this->foyer();

        foreach ([
            ['depense', 100.00, '2027-01-06', 'E2E TEST Alim'],
            ['depense', 60.00, '2027-01-07', null], // sans catégorie
        ] as [$type, $montant, $date, $cat]) {
            $this->actingAs($user)
                ->withHeader('X-Household-Id', $household->id)
                ->postJson('/api/transactions', [
                    'type' => $type, 'amount' => $montant, 'account_id' => $account->id,
                    'entry_date' => $date, 'category' => $cat,
                ])->assertStatus(201);
        }

        $report = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->getJson('/api/reports/summary?from=2027-01-01&to=2027-01-31')->json('data');

        $categories = collect($report['top_expense_categories'])->pluck('category')->all();
        $this->assertContains('Sans catégorie', $categories, 'La ligne « Sans catégorie » doit être présente (classement à 100 %)');
        $this->assertContains('E2E TEST Alim', $categories);

        // Somme des totaux = 160.00 exactement (100 % du classement).
        $sum = '0';
        foreach ($report['top_expense_categories'] as $row) {
            $sum = bcadd($sum, $row['total'], 4);
        }
        $this->assertTrue(bccomp($sum, '160.0000', 4) === 0);
    }

    /** [E2E TEST] Série mensuelle : un point par mois de la fenêtre, montants exacts. */
    public function test_monthly_series(): void
    {
        [$user, $household, $account] = $this->foyer();

        foreach ([
            ['revenu', 1000, '2027-01-05'],
            ['revenu', 2000, '2027-02-05'],
        ] as [$type, $montant, $date]) {
            $this->actingAs($user)
                ->withHeader('X-Household-Id', $household->id)
                ->postJson('/api/transactions', [
                    'type' => $type, 'amount' => $montant, 'account_id' => $account->id, 'entry_date' => $date,
                ])->assertStatus(201);
        }

        $report = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->getJson('/api/reports/summary?from=2027-01-01&to=2027-02-28')->json('data');

        $this->assertCount(2, $report['monthly']);
        $janv = $report['monthly'][0];
        $fevr = $report['monthly'][1];
        $this->assertTrue(bccomp((string) $janv['income'], '1000.0000', 4) === 0);
        $this->assertTrue(bccomp((string) $fevr['income'], '2000.0000', 4) === 0);
    }

    /** [E2E TEST] Isolation : le rapport n'inclut jamais les transactions d'un autre foyer. */
    public function test_report_isolation(): void
    {
        [, $household] = $this->foyer();

        $other = User::factory()->create(['email' => 'e2e-rapport-autre@nexus.local']);
        $otherHousehold = Household::create(['name' => 'E2E TEST Foyer Rapport Autre']);
        HouseholdMember::create([
            'household_id' => $otherHousehold->id, 'user_id' => $other->id, 'role' => 'owner',
        ]);
        $otherAccount = Account::create([
            'household_id' => $otherHousehold->id, 'name' => 'E2E TEST Compte Rapport Autre',
            'type' => 'courant', 'currency' => 'EUR', 'initial_balance' => 0,
        ]);
        $this->actingAs($other)
            ->withHeader('X-Household-Id', $otherHousehold->id)
            ->postJson('/api/transactions', [
                'type' => 'revenu', 'amount' => 9999.99, 'account_id' => $otherAccount->id,
                'entry_date' => '2027-01-20',
            ])->assertStatus(201);

        $user = User::where('email', 'e2e-rapport@nexus.local')->firstOrFail();
        $report = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->getJson('/api/reports/summary?from=2027-01-01&to=2027-01-31')->json('data');

        $this->assertTrue(bccomp((string) $report['totals']['income'], '0', 4) === 0,
            'Fuite inter-foyers : revenu de l\'autre foyer visible au rapport !');
    }
}