<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Projects\Models\Project;
use App\Modules\Transactions\Models\Transaction;
use App\Modules\Workspaces\Models\Household;
use App\Modules\Workspaces\Models\HouseholdMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * [E2E TEST] Filtre project_id de GET /transactions (§4A volet 7 : historique financier d'un projet).
 * Vérifie : filtrage exact, liste complète sans filtre, isolation foyer, id inconnu → liste vide.
 */
class TransactionProjectFilterTest extends TestCase
{
    use RefreshDatabase;

    private function foyer(): array
    {
        $user = User::factory()->create(['email' => 'e2e-filtre-tx@nexus.local', 'name' => 'E2E TEST Filtre TX']);
        $household = Household::create(['name' => 'E2E TEST Foyer Filtre TX']);
        HouseholdMember::create(['household_id' => $household->id, 'user_id' => $user->id, 'role' => 'owner']);
        $account = Account::create([
            'household_id' => $household->id, 'name' => 'E2E TEST Compte Filtre',
            'type' => 'courant', 'currency' => 'EUR', 'initial_balance' => 0,
        ]);

        return [$user, $household, $account];
    }

    private function projet(Household $household, string $name): Project
    {
        return Project::create(['household_id' => $household->id, 'name' => $name, 'status' => 'en_cours', 'kind' => 'personnel']);
    }

    private function depense(Household $household, Account $account, ?Project $projet, string $amount): Transaction
    {
        return Transaction::create([
            'household_id' => $household->id, 'account_id' => $account->id,
            'project_id'   => $projet?->id, 'type' => 'depense', 'amount' => $amount,
            'entry_date'   => now()->toDateString(), 'description' => 'E2E TEST filtre',
        ]);
    }

    public function test_filter_returns_only_linked_transactions(): void
    {
        [$user, $household, $account] = $this->foyer();
        $projetA = $this->projet($household, 'E2E TEST Projet A');
        $projetB = $this->projet($household, 'E2E TEST Projet B');

        $tA = $this->depense($household, $account, $projetA, '100.00');
        $tB = $this->depense($household, $account, $projetB, '50.00');
        $this->depense($household, $account, null, '25.00'); // sans projet

        $auth = $user;
        $headers = ['X-Household-Id' => $household->id];

        $sansFiltre = $this->actingAs($auth)->withHeader('X-Household-Id', $headers['X-Household-Id'])
            ->getJson('/api/transactions')->assertOk();
        $this->assertCount(3, $sansFiltre->json('data'));

        $filtreA = $this->actingAs($auth)->withHeader('X-Household-Id', $headers['X-Household-Id'])
            ->getJson('/api/transactions?project_id=' . $projetA->id)->assertOk();
        $ids = array_column($filtreA->json('data'), 'id');
        $this->assertSame([$tA->id], $ids);

        $filtreB = $this->actingAs($auth)->withHeader('X-Household-Id', $headers['X-Household-Id'])
            ->getJson('/api/transactions?project_id=' . $projetB->id)->assertOk();
        $this->assertSame([$tB->id], array_column($filtreB->json('data'), 'id'));

        // Id inconnu → liste vide honnête (jamais d'erreur masquée).
        $vide = $this->actingAs($auth)->withHeader('X-Household-Id', $headers['X-Household-Id'])
            ->getJson('/api/transactions?project_id=00000000-0000-0000-0000-000000000000')->assertOk();
        $this->assertCount(0, $vide->json('data'));

        // Isolation foyer (règle 3) : un foyer tiers ne voit jamais les transactions d'ici.
        $autre = Household::create(['name' => 'E2E TEST Foyer Tiers Filtre']);
        HouseholdMember::create(['household_id' => $autre->id, 'user_id' => $user->id, 'role' => 'owner']);
        $tiers = $this->actingAs($auth)->withHeader('X-Household-Id', $autre->id)
            ->getJson('/api/transactions?project_id=' . $projetA->id)->assertOk();
        $this->assertCount(0, $tiers->json('data'));
    }
}