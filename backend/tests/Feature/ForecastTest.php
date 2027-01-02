<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Subscriptions\Models\SubscriptionOccurrence;
use App\Modules\Workspaces\Models\Household;
use App\Modules\Workspaces\Models\HouseholdMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ForecastTest extends TestCase
{
    use RefreshDatabase;

    private function foyer(): array
    {
        $user = User::factory()->create(['email' => 'e2e-prev@nexus.local', 'name' => 'E2E TEST prev']);
        $household = Household::create(['name' => 'E2E TEST Foyer Prévisions']);
        HouseholdMember::create([
            'household_id' => $household->id, 'user_id' => $user->id, 'role' => 'owner',
        ]);
        $account = Account::create([
            'household_id' => $household->id, 'name' => 'E2E TEST Compte Prev',
            'type' => 'courant', 'currency' => 'EUR', 'initial_balance' => 0,
        ]);

        return [$user, $household, $account];
    }

    private function depense(string $userId, string $householdId, string $accountId, float $montant, string $date): void
    {
        $this->actingAs(User::find($userId))
            ->withHeader('X-Household-Id', $householdId)
            ->postJson('/api/transactions', [
                'type' => 'depense', 'amount' => $montant, 'account_id' => $accountId, 'entry_date' => $date,
            ])->assertStatus(201);
    }

    /** [E2E TEST] Projection à 4 horizons avec hypothèses explicites et incertitude signalée. */
    public function test_forecast_has_four_horizons_with_assumptions(): void
    {
        [$user, $household, $account] = $this->foyer();

        // Historique : 3 mois de revenu 1000 et dépense 400 (via transactions réelles).
        foreach ([['2026-10-05', 1000], ['2026-11-05', 1000], ['2026-12-05', 1000]] as [$date, $montant]) {
            $this->actingAs($user)
                ->withHeader('X-Household-Id', $household->id)
                ->postJson('/api/transactions', [
                    'type' => 'revenu', 'amount' => $montant, 'account_id' => $account->id, 'entry_date' => $date,
                ])->assertStatus(201);
        }
        foreach ([['2026-10-10', 400], ['2026-11-10', 400], ['2026-12-10', 400]] as [$date, $montant]) {
            $this->depense($user->id, $household->id, $account->id, $montant, $date);
        }

        $forecast = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->getJson('/api/forecasts')->json('data');

        $this->assertCount(4, $forecast['projections']);
        $horizons = array_column($forecast['projections'], 'horizon_days');
        $this->assertSame([7, 30, 60, 90], $horizons);

        $h30 = $forecast['projections'][1];
        // Revenu projeté 30j ≈ moyenne mensuelle (1000) ; dépense ≈ 400 + charges abonnements.
        $this->assertTrue(bccomp((string) $h30['projected_income'], '1000.0000', 2) === 0,
            'Revenu projeté 30j attendu ~1000, obtenu '.$h30['projected_income']);
        $this->assertArrayHasKey('assumptions', $h30);
        $this->assertSame('moyenne_mobile_3_mois', $h30['assumptions']['method']);
        $this->assertNotNull($h30['assumptions']['uncertainty']);
    }

    /** [E2E TEST] Échéances d'abonnements ajoutées aux dépenses projetées (calendrier réel). */
    public function test_subscription_charges_included(): void
    {
        [$user, $household, $account] = $this->foyer();

        // Abonnement mensuel de 50 € échéance demain → doit apparaître dans les horizons 7/30/60/90.
        $subId = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->postJson('/api/subscriptions', [
                'name' => 'E2E TEST Abonnement Prévision',
                'amount' => 50,
                'frequency' => 'monthly',
                'first_charge' => now()->addDay()->toDateString(),
                'account_id' => $account->id,
            ])->json('data.id');

        $forecast = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->getJson('/api/forecasts')->json('data');

        $h7 = $forecast['projections'][0];
        $this->assertTrue(bccomp((string) $h7['subscriptions_due'], '50.0000', 4) === 0,
            'Charge abonnements attendue 50, obtenue '.$h7['subscriptions_due']);

        // Et elle est bien comptée dans la dépense projetée.
        $this->assertTrue(bccomp((string) $h7['projected_expense'], '50.0000', 4) === 0);
    }

    /** [E2E TEST] Foyer sans données : projection à zéro, hypothèses honnêtes (jamais de fausse donnée). */
    public function test_empty_household_projects_zero_with_honest_assumptions(): void
    {
        [$user, $household] = $this->foyer();

        $forecast = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->getJson('/api/forecasts')->json('data');

        $h30 = $forecast['projections'][1];
        $this->assertTrue(bccomp((string) $h30['projected_income'], '0', 4) === 0);
        $this->assertSame(1, $forecast['history_months']); // historique vide compté comme 1 mois minimal
        $this->assertArrayHasKey('assumptions', $h30);
    }

    /** [E2E TEST] Isolation : prévisions d'un foyer n'incluent jamais les données d'un autre. */
    public function test_forecast_isolation(): void
    {
        [, $household, $account] = $this->foyer();

        // L'autre foyer a 5000 de revenus — le nôtre doit rester à 0.
        $other = User::factory()->create(['email' => 'e2e-prev-autre@nexus.local']);
        $otherHousehold = Household::create(['name' => 'E2E TEST Foyer Prév Autre']);
        HouseholdMember::create([
            'household_id' => $otherHousehold->id, 'user_id' => $other->id, 'role' => 'owner',
        ]);
        $otherAccount = Account::create([
            'household_id' => $otherHousehold->id, 'name' => 'E2E TEST Compte Prev Autre',
            'type' => 'courant', 'currency' => 'EUR', 'initial_balance' => 0,
        ]);
        $this->actingAs($other)
            ->withHeader('X-Household-Id', $otherHousehold->id)
            ->postJson('/api/transactions', [
                'type' => 'revenu', 'amount' => 5000, 'account_id' => $otherAccount->id,
                'entry_date' => now()->subDays(10)->toDateString(),
            ])->assertStatus(201);

        $user = User::where('email', 'e2e-prev@nexus.local')->firstOrFail();
        $forecast = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->getJson('/api/forecasts')->json('data');

        $h30 = $forecast['projections'][1];
        $this->assertTrue(bccomp((string) $h30['projected_income'], '0', 4) === 0,
            'Fuite inter-foyers : revenu de l\'autre foyer visible !');
    }
}