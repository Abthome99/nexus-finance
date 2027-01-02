<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Savings\Models\SavingsGoal;
use App\Modules\Workspaces\Models\Household;
use App\Modules\Workspaces\Models\HouseholdMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SavingsTest extends TestCase
{
    use RefreshDatabase;

    private function foyer(): array
    {
        $user = User::factory()->create(['email' => 'e2e-epargne@nexus.local', 'name' => 'E2E TEST épargne']);
        $household = Household::create(['name' => 'E2E TEST Foyer Épargne']);
        HouseholdMember::create([
            'household_id' => $household->id, 'user_id' => $user->id, 'role' => 'owner',
        ]);

        return [$user, $household];
    }

    /** [E2E TEST] Création d'objectif + progression exacte après versements. */
    public function test_goal_progress_after_contributions(): void
    {
        [$user, $household] = $this->foyer();

        $goalResponse = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->postJson('/api/savings/goals', [
                'name' => 'E2E TEST Voile janvier 2028',
                'target_amount' => 3500,
                'target_date' => '2028-01-15',
            ]);
        $goalResponse->assertStatus(201);
        $goalId = $goalResponse->json('data.goal_id');

        // Versements : 630 + 100,25 → solde 730.25, reste 2769.75, ~20.86 %.
        foreach ([[630, '2027-01-05'], [100.25, '2027-01-20']] as [$montant, $date]) {
            $this->actingAs($user)
                ->withHeader('X-Household-Id', $household->id)
                ->postJson("/api/savings/goals/{$goalId}/contribute", [
                    'type' => 'deposit', 'amount' => $montant, 'contribution_date' => $date,
                ])->assertStatus(201);
        }

        $progress = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->getJson('/api/savings/goals')->json('data')[0];

        $this->assertTrue(bccomp((string) $progress['balance'], '730.2500', 4) === 0, 'Solde attendu 730.25, obtenu '.$progress['balance']);
        $this->assertTrue(bccomp((string) $progress['remaining'], '2769.7500', 4) === 0);
        $this->assertSame('20.86', $progress['percent']); // 730.25/3500 = 20.864... → 20.86
        $this->assertNotNull($progress['eta']); // prévision de réalisation calculée
    }

    /** [E2E TEST] Retrait au-delà du solde : rejeté 422 (solde jamais négatif). */
    public function test_withdrawal_beyond_balance_is_rejected(): void
    {
        [$user, $household] = $this->foyer();

        $goalId = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->postJson('/api/savings/goals', [
                'name' => 'E2E TEST Retrait Refusé', 'target_amount' => 1000,
            ])->json('data.goal_id');

        $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->postJson("/api/savings/goals/{$goalId}/contribute", [
                'type' => 'deposit', 'amount' => 50, 'contribution_date' => '2027-01-10',
            ])->assertStatus(201);

        $response = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->postJson("/api/savings/goals/{$goalId}/contribute", [
                'type' => 'withdrawal', 'amount' => 999, 'contribution_date' => '2027-01-12',
            ]);

        $response->assertStatus(422);
    }

    /** [E2E TEST] Objectif atteint : statut achieved = true, percent ≥ 100. */
    public function test_goal_achievement(): void
    {
        [$user, $household] = $this->foyer();

        $goalId = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->postJson('/api/savings/goals', [
                'name' => 'E2E TEST Objectif Atteint', 'target_amount' => 500,
            ])->json('data.goal_id');

        $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->postJson("/api/savings/goals/{$goalId}/contribute", [
                'type' => 'deposit', 'amount' => 500, 'contribution_date' => '2027-01-10',
            ])->assertStatus(201);

        $progress = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->getJson('/api/savings/goals')->json('data')[0];

        $this->assertTrue($progress['achieved']);
        $this->assertSame('100.00', $progress['percent']);
        $this->assertNull($progress['eta']); // plus de réalisation à prévoir
    }

    /** [E2E TEST] Isolation : objectifs d'un foyer invisibles aux autres utilisateurs. */
    public function test_savings_isolation(): void
    {
        [, $household] = $this->foyer();

        $other = User::factory()->create(['email' => 'e2e-epargne-autre@nexus.local']);
        $otherHousehold = Household::create(['name' => 'E2E TEST Foyer Épargne Autre']);
        HouseholdMember::create([
            'household_id' => $otherHousehold->id, 'user_id' => $other->id, 'role' => 'owner',
        ]);
        $this->actingAs($other)
            ->withHeader('X-Household-Id', $otherHousehold->id)
            ->postJson('/api/savings/goals', [
                'name' => 'E2E TEST Objectif Privé', 'target_amount' => 42,
            ])->assertStatus(201);

        $user = User::where('email', 'e2e-epargne@nexus.local')->firstOrFail();
        $goals = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->getJson('/api/savings/goals')->json('data');

        foreach ($goals as $g) {
            $this->assertNotSame('E2E TEST Objectif Privé', $g['name'], 'Fuite inter-foyers sur l\'épargne !');
        }
    }
}