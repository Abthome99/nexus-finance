<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Subscriptions\Models\SubscriptionOccurrence;
use App\Modules\Workspaces\Models\Household;
use App\Modules\Workspaces\Models\HouseholdMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private function foyer(): array
    {
        $user = User::factory()->create(['email' => 'e2e-dash@nexus.local', 'name' => 'E2E TEST dash']);
        $household = Household::create(['name' => 'E2E TEST Foyer Dash']);
        HouseholdMember::create([
            'household_id' => $household->id, 'user_id' => $user->id, 'role' => 'owner',
        ]);
        $account = Account::create([
            'household_id' => $household->id, 'name' => 'E2E TEST Compte Dash',
            'type' => 'courant', 'currency' => 'EUR', 'initial_balance' => 1000,
        ]);

        return [$user, $household, $account];
    }

    /** [E2E TEST] KPIs exacts : solde total, revenus/dépenses du mois (virements exclus), reste à vivre. */
    public function test_dashboard_kpis_are_exact(): void
    {
        [$user, $household, $account] = $this->foyer();
        $thisMonth = now()->toDateString();

        // Revenu 2500.75 + dépense 120.30 + virement interne 300 (doit être IGNORED des flux).
        foreach ([
            ['revenu', 2500.75],
            ['depense', 120.30],
        ] as [$type, $montant]) {
            $this->actingAs($user)
                ->withHeader('X-Household-Id', $household->id)
                ->postJson('/api/transactions', [
                    'type' => $type, 'amount' => $montant, 'account_id' => $account->id, 'entry_date' => $thisMonth,
                ])->assertStatus(201);
        }

        $autre = Account::create([
            'household_id' => $household->id, 'name' => 'E2E TEST Compte Bis Dash',
            'type' => 'epargne', 'currency' => 'EUR', 'initial_balance' => 0,
        ]);
        $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->postJson('/api/transactions', [
                'type' => 'virement', 'amount' => 300, 'account_id' => $account->id,
                'account_id_to' => $autre->id, 'entry_date' => $thisMonth,
            ])->assertStatus(201);

        $dash = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->getJson('/api/dashboard')->json('data');

        // Revenus du mois : 2500.75 exact ; dépenses : 120.30 exact (virement exclu).
        $this->assertTrue(bccomp((string) $dash['income_this_month'], '2500.7500', 4) === 0,
            'Revenus mois attendus 2500.75, obtenus '.$dash['income_this_month']);
        $this->assertTrue(bccomp((string) $dash['expense_this_month'], '120.3000', 4) === 0,
            'Dépenses mois attendues 120.30, obtenues '.$dash['expense_this_month']);
        $this->assertTrue(bccomp((string) $dash['net_this_month'], '2380.4500', 4) === 0);

        // Solde total : 1000 (initial) + 2500.75 − 120.30 − 300 (virement sortant) + 300 (virement entrant) = 3380.45.
        $this->assertTrue(bccomp((string) $dash['total_balance'], '3380.4500', 4) === 0,
            'Solde total attendu 3380.45, obtenu '.$dash['total_balance']);
    }

    /** [E2E TEST] Charges fixes du mois + reste à vivre (revenus − charges). */
    public function test_reste_a_vivre(): void
    {
        [$user, $household, $account] = $this->foyer();

        // Abonnement de 77.70 échéance ce mois.
        $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->postJson('/api/subscriptions', [
                'name' => 'E2E TEST Abonnement Dash', 'amount' => 77.70,
                'frequency' => 'monthly', 'first_charge' => now()->toDateString(),
                'account_id' => $account->id,
            ])->assertStatus(201);

        // Revenu ce mois : 500.
        $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->postJson('/api/transactions', [
                'type' => 'revenu', 'amount' => 500, 'account_id' => $account->id,
                'entry_date' => now()->toDateString(),
            ])->assertStatus(201);

        $dash = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->getJson('/api/dashboard')->json('data');

        $this->assertTrue(bccomp((string) $dash['fixed_charges_this_month'], '77.7000', 4) === 0);
        // Reste à vivre = 500 − 77.70 = 422.30.
        $this->assertTrue(bccomp((string) $dash['reste_a_vivre'], '422.3000', 4) === 0,
            'Reste à vivre attendu 422.30, obtenu '.$dash['reste_a_vivre']);
    }

    /** [E2E TEST] Isolation : le dashboard d'un foyer n'inclut jamais les données d'un autre. */
    public function test_dashboard_isolation(): void
    {
        [, $household, $account] = $this->foyer();

        $other = User::factory()->create(['email' => 'e2e-dash-autre@nexus.local']);
        $otherHousehold = Household::create(['name' => 'E2E TEST Foyer Dash Autre']);
        HouseholdMember::create([
            'household_id' => $otherHousehold->id, 'user_id' => $other->id, 'role' => 'owner',
        ]);
        $otherAccount = Account::create([
            'household_id' => $otherHousehold->id, 'name' => 'E2E TEST Compte Dash Autre',
            'type' => 'courant', 'currency' => 'EUR', 'initial_balance' => 0,
        ]);
        $this->actingAs($other)
            ->withHeader('X-Household-Id', $otherHousehold->id)
            ->postJson('/api/transactions', [
                'type' => 'revenu', 'amount' => 9999, 'account_id' => $otherAccount->id,
                'entry_date' => now()->toDateString(),
            ])->assertStatus(201);

        $user = User::where('email', 'e2e-dash@nexus.local')->firstOrFail();
        $dash = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->getJson('/api/dashboard')->json('data');

        $this->assertTrue(bccomp((string) $dash['income_this_month'], '0', 4) === 0,
            'Fuite inter-foyers : revenu de l\'autre foyer visible au dashboard !');
    }
}