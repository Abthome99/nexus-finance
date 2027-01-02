<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Subscriptions\Models\SubscriptionOccurrence;
use App\Modules\Workspaces\Models\Household;
use App\Modules\Workspaces\Models\HouseholdMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SubscriptionTest extends TestCase
{
    use RefreshDatabase;

    private function foyerAvecCompte(): array
    {
        $user = User::factory()->create(['email' => 'e2e-sub@nexus.local', 'name' => 'E2E TEST sub']);
        $household = Household::create(['name' => 'E2E TEST Foyer Sub']);
        HouseholdMember::create([
            'household_id' => $household->id, 'user_id' => $user->id, 'role' => 'owner',
        ]);
        $account = Account::create([
            'household_id' => $household->id, 'name' => 'E2E TEST Compte Sub',
            'type' => 'courant', 'currency' => 'EUR', 'initial_balance' => 1000,
        ]);

        return [$user, $household, $account];
    }

    /** [E2E TEST] Création d'abonnement : échéances générées (y compris écoulées), idempotence au re-run. */
    public function test_subscription_generates_occurrences_idempotently(): void
    {
        [$user, $household, $account] = $this->foyerAvecCompte();

        $response = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->postJson('/api/subscriptions', [
                'name' => 'E2E TEST Abonnement Streaming',
                'amount' => 12.99,
                'frequency' => 'monthly',
                'first_charge' => now()->subMonths(2)->toDateString(), // démarrer dans le passé
                'account_id' => $account->id,
            ]);
        $response->assertStatus(201);

        $subId = $response->json('data.id');
        $countAfterCreate = SubscriptionOccurrence::where('subscription_id', $subId)->count();
        $this->assertGreaterThan(0, $countAfterCreate);

        // Re-run de la génération : AUCUN doublon (contrainte UNIQUE + vérif exists).
        $service = app(\App\Modules\Subscriptions\Services\SubscriptionService::class);
        $subscription = \App\Modules\Subscriptions\Models\Subscription::find($subId);
        $created = $service->generateOccurrences($subscription);
        $this->assertSame(0, $created);
        $this->assertSame($countAfterCreate, SubscriptionOccurrence::where('subscription_id', $subId)->count());
    }

    /** [E2E TEST] Échéance écoulée non payée → statut overdue (jamais invisible). */
    public function test_past_unpaid_occurrence_is_overdue(): void
    {
        [$user, $household, $account] = $this->foyerAvecCompte();

        $subId = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->postJson('/api/subscriptions', [
                'name' => 'E2E TEST Abonnement Overdue',
                'amount' => 9.99,
                'frequency' => 'monthly',
                'first_charge' => now()->subMonths(3)->toDateString(),
                'account_id' => $account->id,
            ])->json('data.id');

        $overdue = SubscriptionOccurrence::where('subscription_id', $subId)
            ->where('due_date', '<', now()->toDateString())
            ->where('status', 'overdue')
            ->count();
        $this->assertGreaterThan(0, $overdue);
    }

    /** [E2E TEST] Marquer payé : crée la dépense (écriture équilibrée) et lie la transaction à l'échéance. */
    public function test_mark_paid_creates_linked_expense(): void
    {
        [$user, $household, $account] = $this->foyerAvecCompte();

        $subId = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->postJson('/api/subscriptions', [
                'name' => 'E2E TEST Abonnement à Payer',
                'amount' => 77.70,
                'frequency' => 'monthly',
                'first_charge' => now()->toDateString(),
                'account_id' => $account->id,
            ])->json('data.id');

        $occurrence = SubscriptionOccurrence::where('subscription_id', $subId)
            ->where('due_date', now()->toDateString())
            ->firstOrFail();

        $response = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->postJson("/api/subscriptions/occurrences/{$occurrence->id}/mark-paid", []);

        $response->assertStatus(200);
        $txId = $response->json('transaction_id');
        $this->assertNotNull($txId);

        // La transaction existe, est bien une dépense du montant exact, liée à l'échéance.
        $this->assertDatabaseHas('transactions', [
            'id' => $txId,
            'household_id' => $household->id,
            'type' => 'depense',
            'amount' => 77.70,
            'source' => 'mark_paid',
        ]);
        $occ = SubscriptionOccurrence::find($occurrence->id);
        $this->assertSame('paid', $occ->status);
        $this->assertSame($txId, $occ->transaction_id);
    }

    /** [E2E TEST] Anti-double : marquer deux fois la même échéance est refusé. */
    public function test_double_mark_paid_is_rejected(): void
    {
        [$user, $household, $account] = $this->foyerAvecCompte();

        $subId = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->postJson('/api/subscriptions', [
                'name' => 'E2E TEST Abonnement Double',
                'amount' => 20,
                'frequency' => 'monthly',
                'first_charge' => now()->toDateString(),
                'account_id' => $account->id,
            ])->json('data.id');

        $occurrence = SubscriptionOccurrence::where('subscription_id', $subId)->firstOrFail();

        $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->postJson("/api/subscriptions/occurrences/{$occurrence->id}/mark-paid", [])
            ->assertStatus(200);

        // Second appel : refusé (déjà payée).
        $response = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->postJson("/api/subscriptions/occurrences/{$occurrence->id}/mark-paid", []);
        $response->assertStatus(422);
    }

    /** [E2E TEST] Isolation : souscriptions d'un foyer invisibles aux autres. */
    public function test_subscription_isolation(): void
    {
        [, $household, $account] = $this->foyerAvecCompte();

        $other = User::factory()->create(['email' => 'e2e-sub-autre@nexus.local']);
        $otherHousehold = Household::create(['name' => 'E2E TEST Foyer Sub Autre']);
        HouseholdMember::create([
            'household_id' => $otherHousehold->id, 'user_id' => $other->id, 'role' => 'owner',
        ]);
        $otherAccount = Account::create([
            'household_id' => $otherHousehold->id, 'name' => 'E2E TEST Compte Sub Autre',
            'type' => 'courant', 'currency' => 'EUR', 'initial_balance' => 0,
        ]);
        $this->actingAs($other)
            ->withHeader('X-Household-Id', $otherHousehold->id)
            ->postJson('/api/subscriptions', [
                'name' => 'E2E TEST Abonnement Privé', 'amount' => 5,
                'frequency' => 'monthly', 'first_charge' => now()->toDateString(),
                'account_id' => $otherAccount->id,
            ])->assertStatus(201);

        $user = User::where('email', 'e2e-sub@nexus.local')->firstOrFail();
        $subs = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->getJson('/api/subscriptions')->json('data');

        foreach ($subs as $s) {
            $this->assertNotSame('E2E TEST Abonnement Privé', $s['name'], 'Fuite inter-foyers sur les abonnements !');
        }
    }
}