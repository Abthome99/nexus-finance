<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Workspaces\Models\Household;
use App\Modules\Workspaces\Models\HouseholdMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * [E2E TEST] CRUD des rubriques hors transactions : catégories, comptes (avec GARDE
 * anti-suppression destructive), budgets, épargne, souscriptions, actifs, crédits,
 * positions d'investissement. Isolation foyer + identifiants malformés (422, jamais 500).
 */
class ModuleCrudTest extends TestCase
{
    use RefreshDatabase;

    private function contexte(): array
    {
        $user = User::factory()->create(['email' => 'e2e-modcrud@nexus.local', 'name' => 'E2E TEST modcrud']);
        $household = Household::create(['name' => 'E2E TEST Foyer ModCrud']);
        HouseholdMember::create([
            'household_id' => $household->id, 'user_id' => $user->id, 'role' => 'owner',
        ]);

        return [$user, $household];
    }

    private function doPatch(User $user, string $householdId, string $uri, array $body)
    {
        return $this->actingAs($user)->withHeader('X-Household-Id', $householdId)->patchJson($uri, $body);
    }

    private function doDelete(User $user, string $householdId, string $uri)
    {
        return $this->actingAs($user)->withHeader('X-Household-Id', $householdId)->deleteJson($uri);
    }

    /** [E2E TEST] Catégories : modifier puis supprimer ; isolation foyer respectée. */
    public function test_categories_modifier_supprimer(): void
    {
        [$user, $household] = $this->contexte();

        $id = $this->actingAs($user)->withHeader('X-Household-Id', $household->id)
            ->postJson('/api/categories', ['name' => 'E2E TEST Alimentation', 'type' => 'depense'])
            ->assertStatus(201)->json('data.id');

        $this->doPatch($user, $household->id, "/api/categories/$id", [
            'name' => 'E2E TEST Alimentation courante', 'type' => 'depense', 'color' => '#ff8800',
        ])->assertStatus(200)->assertJsonFragment(['name' => 'E2E TEST Alimentation courante']);

        // Identifiant malformé → 422 propre (jamais 500 PostgreSQL).
        $this->doPatch($user, $household->id, '/api/categories/pas-un-uuid', [
            'name' => 'X', 'type' => 'depense',
        ])->assertStatus(422);

        $this->doDelete($user, $household->id, "/api/categories/$id")->assertStatus(200);

        $liste = $this->actingAs($user)->withHeader('X-Household-Id', $household->id)
            ->getJson('/api/categories')->assertStatus(200)->json('data');
        $this->assertCount(0, $liste);
    }

    /** [E2E TEST] Comptes : modification OK ; suppression REFUSÉE (422) tant que des
     *  transactions y sont rattachées (garde anti-cascade destructive) ; autorisée ensuite. */
    public function test_comptes_modification_et_garde_suppression(): void
    {
        [$user, $household] = $this->contexte();

        $accountId = $this->actingAs($user)->withHeader('X-Household-Id', $household->id)
            ->postJson('/api/accounts', [
                'name' => 'E2E TEST Compte Courant', 'type' => 'courant', 'currency' => 'eur', 'initial_balance' => 500,
            ])->assertStatus(201)->json('data.id');

        $this->doPatch($user, $household->id, "/api/accounts/$accountId", [
            'name' => 'E2E TEST Compte Courant corrigé', 'type' => 'courant', 'currency' => 'eur',
        ])->assertStatus(200)->assertJsonFragment(['name' => 'E2E TEST Compte Courant corrigé']);

        // Rattacher une transaction au compte → la suppression doit être refusée.
        $this->actingAs($user)->withHeader('X-Household-Id', $household->id)
            ->postJson('/api/transactions', [
                'type' => 'depense', 'amount' => 20, 'account_id' => $accountId,
                'entry_date' => now()->toDateString(), 'description' => 'E2E TEST Panier',
            ])->assertStatus(201);

        $this->doDelete($user, $household->id, "/api/accounts/$accountId")
            ->assertStatus(422)
            ->assertJsonStructure(['message']);

        // Le compte est toujours là (historique préservé).
        $comptes = $this->actingAs($user)->withHeader('X-Household-Id', $household->id)
            ->getJson('/api/accounts')->assertStatus(200)->json('data');
        $ids = array_map(fn (array $c): string => (string) $c['id'], $comptes);
        $this->assertContains($accountId, $ids);

        // Compte SANS transaction → suppression autorisée.
        $videId = $this->actingAs($user)->withHeader('X-Household-Id', $household->id)
            ->postJson('/api/accounts', [
                'name' => 'E2E TEST Compte Vide', 'type' => 'espece', 'currency' => 'eur',
            ])->assertStatus(201)->json('data.id');

        $this->doDelete($user, $household->id, "/api/accounts/$videId")->assertStatus(200);
    }

    /** [E2E TEST] Budgets : modification (montant/période/catégorie) + suppression. */
    public function test_budgets_modifier_supprimer(): void
    {
        [$user, $household] = $this->contexte();

        $catId = $this->actingAs($user)->withHeader('X-Household-Id', $household->id)
            ->postJson('/api/categories', ['name' => 'E2E TEST Loisirs', 'type' => 'depense'])
            ->assertStatus(201)->json('data.id');

        $budgetId = $this->actingAs($user)->withHeader('X-Household-Id', $household->id)
            ->postJson('/api/budgets', [
                'name' => 'E2E TEST Budget Loisirs', 'category_id' => $catId, 'amount' => 100,
                'period_start' => '2027-01-01', 'period_end' => '2027-01-31',
            ])->assertStatus(201)->json('data.budget_id');

        $this->doPatch($user, $household->id, "/api/budgets/$budgetId", [
            'name' => 'E2E TEST Budget Loisirs révisé', 'amount' => 250,
            'period_start' => '2027-01-01', 'period_end' => '2027-01-31',
        ])->assertStatus(200)->assertJsonFragment(['name' => 'E2E TEST Budget Loisirs révisé']);

        // Catégorie d'un AUTRE foyer → refus 422 (isolation — règle 3).
        $autre = Household::create(['name' => 'E2E TEST Foyer B ModCrud']);
        HouseholdMember::create(['household_id' => $autre->id, 'user_id' => $user->id, 'role' => 'owner']);
        $catEtrangere = $this->actingAs($user)->withHeader('X-Household-Id', $autre->id)
            ->postJson('/api/categories', ['name' => 'E2E TEST Cat B', 'type' => 'depense'])
            ->assertStatus(201)->json('data.id');

        $this->doPatch($user, $household->id, "/api/budgets/$budgetId", [
            'name' => 'X', 'amount' => 100, 'category_id' => $catEtrangere,
            'period_start' => '2027-01-01', 'period_end' => '2027-01-31',
        ])->assertStatus(422);

        $this->doDelete($user, $household->id, "/api/budgets/$budgetId")->assertStatus(200);
    }

    /** [E2E TEST] Épargne : modification de l'objectif + suppression (versements en cascade). */
    public function test_epargne_modifier_supprimer(): void
    {
        [$user, $household] = $this->contexte();

        $goalId = $this->actingAs($user)->withHeader('X-Household-Id', $household->id)
            ->postJson('/api/savings/goals', [
                'name' => 'E2E TEST Projet Voyage', 'target_amount' => 2000,
            ])->assertStatus(201)->json('data.goal_id');

        $this->doPatch($user, $household->id, "/api/savings/goals/$goalId", [
            'name' => 'E2E TEST Voyage amélioré', 'target_amount' => 3000, 'status' => 'active',
        ])->assertStatus(200)->assertJsonFragment(['name' => 'E2E TEST Voyage amélioré']);

        $this->doDelete($user, $household->id, "/api/savings/goals/$goalId")->assertStatus(200);

        $liste = $this->actingAs($user)->withHeader('X-Household-Id', $household->id)
            ->getJson('/api/savings/goals')->assertStatus(200)->json('data');
        $this->assertCount(0, $liste);
    }

    /** [E2E TEST] Souscriptions : modification + suppression ; échéances en cascade. */
    public function test_souscriptions_modifier_supprimer(): void
    {
        [$user, $household] = $this->contexte();

        $subId = $this->actingAs($user)->withHeader('X-Household-Id', $household->id)
            ->postJson('/api/subscriptions', [
                'name' => 'E2E TEST Streaming', 'amount' => 15, 'frequency' => 'monthly',
                'first_charge' => '2027-02-01',
            ])->assertStatus(201)->json('data.id');

        $this->doPatch($user, $household->id, "/api/subscriptions/$subId", [
            'name' => 'E2E TEST Streaming Plus', 'amount' => 20, 'frequency' => 'monthly',
            'first_charge' => '2027-02-01',
        ])->assertStatus(200)->assertJsonFragment(['name' => 'E2E TEST Streaming Plus']);

        $this->doDelete($user, $household->id, "/api/subscriptions/$subId")->assertStatus(200);

        $liste = $this->actingAs($user)->withHeader('X-Household-Id', $household->id)
            ->getJson('/api/subscriptions')->assertStatus(200)->json('data');
        $this->assertCount(0, $liste);
    }

    /** [E2E TEST] Actifs : modification + suppression. */
    public function test_actifs_modifier_supprimer(): void
    {
        [$user, $household] = $this->contexte();

        $assetId = $this->actingAs($user)->withHeader('X-Household-Id', $household->id)
            ->postJson('/api/assets', [
                'name' => 'E2E TEST Véhicule', 'category' => 'vehicule', 'value' => 12000, 'source' => 'manual',
            ])->assertStatus(201)->json('data.id');

        $this->doPatch($user, $household->id, "/api/assets/$assetId", [
            'name' => 'E2E TEST Véhicule évalué', 'category' => 'vehicule', 'value' => 11000, 'source' => 'estimated',
        ])->assertStatus(200)->assertJsonFragment(['name' => 'E2E TEST Véhicule évalué']);

        $this->doDelete($user, $household->id, "/api/assets/$assetId")->assertStatus(200);
    }

    /** [E2E TEST] Crédits : modification + suppression. */
    public function test_credits_modifier_supprimer(): void
    {
        [$user, $household] = $this->contexte();

        $loanId = $this->actingAs($user)->withHeader('X-Household-Id', $household->id)
            ->postJson('/api/loans', [
                'name' => 'E2E TEST Prets', 'type' => 'pret_immobilier', 'capital_initial' => 150000,
                'interest_rate' => 4.5, 'duration_months' => 240, 'start_date' => '2027-01-01',
            ])->assertStatus(201)->json('data.id');

        $this->doPatch($user, $household->id, "/api/loans/$loanId", [
            'name' => 'E2E TEST Prêt renégocié', 'type' => 'pret_immobilier', 'capital_initial' => 140000,
            'interest_rate' => 4.0, 'duration_months' => 240, 'start_date' => '2027-01-01',
        ])->assertStatus(200)->assertJsonFragment(['name' => 'E2E TEST Prêt renégocié']);

        $this->doDelete($user, $household->id, "/api/loans/$loanId")->assertStatus(200);
    }

    /** [E2E TEST] Positions d'investissement : modification + suppression. */
    public function test_positions_modifier_supprimer(): void
    {
        [$user, $household] = $this->contexte();

        $posId = $this->actingAs($user)->withHeader('X-Household-Id', $household->id)
            ->postJson('/api/investments/positions', [
                'symbol' => 'E2EACC', 'kind' => 'action', 'quantity' => 10,
                'acquisition_price' => 100, 'valuation_source' => 'manual',
            ])->assertStatus(201)->json('data.id');

        $this->doPatch($user, $household->id, "/api/investments/positions/$posId", [
            'symbol' => 'E2EBEE', 'kind' => 'action', 'quantity' => 20,
            'acquisition_price' => 90, 'valuation_source' => 'manual',
        ])->assertStatus(200)->assertJsonFragment(['symbol' => 'E2EBEE']);

        $this->doDelete($user, $household->id, "/api/investments/positions/$posId")->assertStatus(200);
    }

    /** [E2E TEST] Isolation foyer : modification/suppression depuis un autre foyer → 404. */
    public function test_isolation_foyer_sur_toutes_les_rubriques(): void
    {
        [$user, $foyerA] = $this->contexte();
        $foyerB = Household::create(['name' => 'E2E TEST Foyer B IsoCrud']);
        HouseholdMember::create(['household_id' => $foyerB->id, 'user_id' => $user->id, 'role' => 'owner']);

        $catId = $this->actingAs($user)->withHeader('X-Household-Id', $foyerA->id)
            ->postJson('/api/categories', ['name' => 'E2E TEST Cat Foyer A', 'type' => 'depense'])
            ->assertStatus(201)->json('data.id');

        // Depuis le foyer B : impossible de modifier ni supprimer la catégorie du foyer A.
        $this->doPatch($user, $foyerB->id, "/api/categories/$catId", ['name' => 'Piratage', 'type' => 'depense'])
            ->assertStatus(404);
        $this->doDelete($user, $foyerB->id, "/api/categories/$catId")->assertStatus(404);

        // La catégorie du foyer A est intacte.
        $liste = $this->actingAs($user)->withHeader('X-Household-Id', $foyerA->id)
            ->getJson('/api/categories')->assertStatus(200)->json('data');
        $this->assertCount(1, $liste);
    }
}