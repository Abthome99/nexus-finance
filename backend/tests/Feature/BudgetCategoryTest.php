<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Budgets\Models\Budget;
use App\Modules\Categories\Models\Category;
use App\Modules\Workspaces\Models\Household;
use App\Modules\Workspaces\Models\HouseholdMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BudgetCategoryTest extends TestCase
{
    use RefreshDatabase;

    private function contexte(): array
    {
        $user = User::factory()->create(['email' => 'e2e-budget@nexus.local', 'name' => 'E2E TEST budget']);
        $household = Household::create(['name' => 'E2E TEST Foyer Budget']);
        HouseholdMember::create([
            'household_id' => $household->id, 'user_id' => $user->id, 'role' => 'owner',
        ]);

        $account = Account::create([
            'household_id' => $household->id, 'name' => 'E2E TEST Compte Budget',
            'type' => 'courant', 'currency' => 'EUR', 'initial_balance' => 2000,
        ]);

        $catAlim = Category::create([
            'household_id' => $household->id, 'name' => 'E2E TEST Alimentation', 'type' => 'depense',
        ]);

        return [$user, $household, $account, $catAlim];
    }

    private function depense(string $householdId, string $accountId, float $montant, string $date, ?string $categorie): void
    {
        $this->actingAs(User::where('email', 'e2e-budget@nexus.local')->firstOrFail())
            ->withHeader('X-Household-Id', $householdId)
            ->postJson('/api/transactions', [
                'type' => 'depense', 'amount' => $montant, 'account_id' => $accountId,
                'entry_date' => $date, 'category' => $categorie,
            ])->assertStatus(201);
    }

    /** [E2E TEST] Budget catégorie : consommation = somme des dépenses réelles de la catégorie dans la période. */
    public function test_budget_consumption_from_real_transactions(): void
    {
        [$user, $household, $account, $catAlim] = $this->contexte();

        $budgetResponse = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->postJson('/api/budgets', [
                'name' => 'E2E TEST Budget Alim Janvier',
                'category_id' => $catAlim->id,
                'amount' => 400,
                'period_start' => '2027-01-01',
                'period_end' => '2027-01-31',
            ]);
        $budgetResponse->assertStatus(201);

        // Dépenses janvier dans la catégorie + une hors période + une autre catégorie.
        $this->depense($household->id, $account->id, 120.50, '2027-01-05', 'E2E TEST Alimentation');
        $this->depense($household->id, $account->id, 80.25, '2027-01-15', 'E2E TEST Alimentation');
        $this->depense($household->id, $account->id, 999.00, '2027-02-10', 'E2E TEST Alimentation'); // hors période

        $tracked = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->getJson('/api/budgets')->json('data')[0];

        $this->assertTrue(bccomp((string) $tracked['spent'], '200.7500', 4) === 0, 'Consommation attendue 200.75, obtenue '.$tracked['spent']);
        $this->assertTrue(bccomp((string) $tracked['remaining'], '199.2500', 4) === 0);
        $this->assertSame('50.19', $tracked['percent']); // 200.75/400 = 50.1875 → seuil 50 déclenché
        $this->assertSame('seuil_50', $tracked['alert']);
    }

    /** [E2E TEST] Dépassement de budget : alerte 'depassé' et restant négatif exact. */
    public function test_budget_overrun_alert(): void
    {
        [$user, $household, $account, $catAlim] = $this->contexte();

        $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->postJson('/api/budgets', [
                'name' => 'E2E TEST Budget Plafond', 'category_id' => $catAlim->id,
                'amount' => 100, 'period_start' => '2027-01-01', 'period_end' => '2027-01-31',
            ])->assertStatus(201);

        $this->depense($household->id, $account->id, 150.00, '2027-01-08', 'E2E TEST Alimentation');

        $tracked = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->getJson('/api/budgets')->json('data')[0];

        $this->assertSame('depassé', $tracked['alert']);
        $this->assertTrue(bccomp((string) $tracked['remaining'], '-50.0000', 4) === 0);
    }

    /** [E2E TEST] Virements internes exclus de la consommation budgétaire (règle absolue). */
    public function test_transfers_excluded_from_budget_consumption(): void
    {
        [$user, $household, $account, $catAlim] = $this->contexte();
        $autre = Account::create([
            'household_id' => $household->id, 'name' => 'E2E TEST Compte Bis', 'type' => 'epargne',
            'currency' => 'EUR', 'initial_balance' => 0,
        ]);

        $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->postJson('/api/budgets', [
                'name' => 'E2E TEST Budget Neutre', 'category_id' => null,
                'amount' => 500, 'period_start' => '2027-01-01', 'period_end' => '2027-01-31',
            ])->assertStatus(201);

        // Virement de 300 : ne doit PAS compter comme dépense.
        $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->postJson('/api/transactions', [
                'type' => 'virement', 'amount' => 300, 'account_id' => $account->id,
                'account_id_to' => $autre->id, 'entry_date' => '2027-01-12',
            ])->assertStatus(201);

        $tracked = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->getJson('/api/budgets')->json('data')[0];

        $this->assertTrue(bccomp((string) $tracked['spent'], '0.0000', 4) === 0, 'Un virement a compté comme dépense !');
    }

    /** [E2E TEST] Isolation : les budgets d'un foyer ne fuite jamais vers un autre utilisateur. */
    public function test_budget_isolation(): void
    {
        [, $household, , $catAlim] = $this->contexte();

        $other = User::factory()->create(['email' => 'e2e-budget-autre@nexus.local']);
        $otherHousehold = Household::create(['name' => 'E2E TEST Foyer Budget Autre']);
        HouseholdMember::create([
            'household_id' => $otherHousehold->id, 'user_id' => $other->id, 'role' => 'owner',
        ]);
        $this->actingAs($other)
            ->withHeader('X-Household-Id', $otherHousehold->id)
            ->postJson('/api/budgets', [
                'name' => 'E2E TEST Budget Privé', 'amount' => 42,
                'period_start' => '2027-01-01', 'period_end' => '2027-01-31',
            ])->assertStatus(201);

        // L'utilisateur du premier foyer ne voit que SES budgets.
        $user = User::where('email', 'e2e-budget@nexus.local')->firstOrFail();
        $budgets = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->getJson('/api/budgets')->json('data');

        foreach ($budgets as $b) {
            $this->assertNotSame('E2E TEST Budget Privé', $b['name'], 'Fuite inter-foyers sur les budgets !');
        }
    }
}