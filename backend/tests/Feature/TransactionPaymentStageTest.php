<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Workspaces\Models\Household;
use App\Modules\Workspaces\Models\HouseholdMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * [E2E TEST] §4A volet 7 : « acomptes » — payment_stage (acompte|solde) persisté,
 * valeurs invalides refusées (422), absence du champ → NULL honnête.
 */
class TransactionPaymentStageTest extends TestCase
{
    use RefreshDatabase;

    private function foyer(): array
    {
        $user = User::factory()->create(['email' => 'e2e-stages@nexus.local', 'name' => 'E2E TEST Stages']);
        $household = Household::create(['name' => 'E2E TEST Foyer Stages']);
        HouseholdMember::create(['household_id' => $household->id, 'user_id' => $user->id, 'role' => 'owner']);
        $account = Account::create([
            'household_id' => $household->id, 'name' => 'E2E TEST Compte Stages',
            'type' => 'courant', 'currency' => 'EUR', 'initial_balance' => 0,
        ]);

        return [$user, $household, $account];
    }

    public function test_payment_stage_persisted_and_validated(): void
    {
        [$user, $household, $account] = $this->foyer();
        $base = [
            'type' => 'depense', 'amount' => '150.00', 'account_id' => $account->id,
            'entry_date' => now()->toDateString(), 'description' => 'E2E TEST staged',
        ];

        $acompte = $this->actingAs($user)->withHeader('X-Household-Id', $household->id)
            ->postJson('/api/transactions', $base + ['payment_stage' => 'acompte'])->assertStatus(201);
        $this->assertSame('acompte', $acompte->json('data.payment_stage'));

        $solde = $this->actingAs($user)->withHeader('X-Household-Id', $household->id)
            ->postJson('/api/transactions', $base + ['payment_stage' => 'solde'])->assertStatus(201);
        $this->assertSame('solde', $solde->json('data.payment_stage'));

        // Valeur hors enum → 422 (jamais de donnée bizarre en base).
        $this->actingAs($user)->withHeader('X-Household-Id', $household->id)
            ->postJson('/api/transactions', $base + ['payment_stage' => 'acompteX'])->assertStatus(422);

        // Absence du champ → NULL (honnêteté : jamais de valeur inventée).
        $sans = $this->actingAs($user)->withHeader('X-Household-Id', $household->id)
            ->postJson('/api/transactions', $base)->assertStatus(201);
        $this->assertNull($sans->json('data.payment_stage'));
    }
}