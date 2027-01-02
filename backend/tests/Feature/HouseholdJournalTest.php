<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Workspaces\Models\Household;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HouseholdJournalTest extends TestCase
{
    use RefreshDatabase;

    /** [E2E TEST] Création de foyer : le créateur devient owner automatiquement. */
    public function test_create_household_makes_creator_owner(): void
    {
        $user = User::factory()->create(['email' => 'e2e-owner@nexus.local', 'name' => 'E2E TEST owner']);

        $response = $this->withHeader('Authorization', 'Bearer fake')
            ->actingAs($user)
            ->postJson('/api/households', ['name' => 'E2E TEST Foyer Owner']);

        $response->assertStatus(201)
            ->assertJsonPath('data.name', 'E2E TEST Foyer Owner');

        $this->assertDatabaseHas('household_members', [
            'household_id' => $response->json('data.id'),
            'user_id'      => $user->id,
            'role'         => 'owner',
        ]);
    }

    /** [E2E TEST] Isolation foyer : un utilisateur non-membre reçoit 403. */
    public function test_non_member_gets_403_on_journal_access(): void
    {
        $owner  = User::factory()->create(['email' => 'e2e-o2@nexus.local']);
        $stranger = User::factory()->create(['email' => 'e2e-x2@nexus.local']);

        $householdId = Household::create(['name' => 'E2E TEST Foyer Isolė'])->id;
        \App\Modules\Workspaces\Models\HouseholdMember::create([
            'household_id' => $householdId,
            'user_id'      => $owner->id,
            'role'         => 'owner',
        ]);

        $response = $this->actingAs($stranger)
            ->withHeader('X-Household-Id', $householdId)
            ->getJson('/api/journals');

        $response->assertStatus(403);
    }

    /** [E2E TEST] Écriture équilibrée acceptée et persistée avec lignes exactes. */
    public function test_balanced_journal_is_persisted(): void
    {
        $user = User::factory()->create(['email' => 'e2e-compa@nexus.local']);
        $householdId = Household::create(['name' => 'E2E TEST Compta'])->id;
        \App\Modules\Workspaces\Models\HouseholdMember::create([
            'household_id' => $householdId, 'user_id' => $user->id, 'role' => 'owner',
        ]);

        $response = $this->actingAs($user)
            ->withHeader('X-Household-Id', $householdId)
            ->postJson('/api/journals', [
                'entry_date'  => '2027-01-01',
                'description' => 'E2E TEST écriture équilibrée',
                'lines'       => [
                    ['account_code' => '512000', 'debit'  => 150.25, 'label' => 'E2E TEST débit'],
                    ['account_code' => '401000', 'credit' => 150.25, 'label' => 'E2E TEST crédit'],
                ],
            ]);

        $response->assertStatus(201);
        $this->assertDatabaseHas('journals', [
            'household_id' => $householdId,
            'entry_date'   => '2027-01-01',
            'source'       => 'manual',
        ]);
        $this->assertDatabaseHas('journal_lines', [
            'account_code' => '512000',
            'debit'        => 150.25,
        ]);
    }

    /** [E2E TEST] Écriture déséquilibrée rejetée en 422 et RIEN n'est persisté (atomicité). */
    public function test_unbalanced_journal_is_rejected_atomically(): void
    {
        $user = User::factory()->create(['email' => 'e2e-unb@nexus.local']);
        $householdId = Household::create(['name' => 'E2E TEST Déséquilibre'])->id;
        \App\Modules\Workspaces\Models\HouseholdMember::create([
            'household_id' => $householdId, 'user_id' => $user->id, 'role' => 'owner',
        ]);

        $before = \App\Modules\Accounting\Models\Journal::count();

        $response = $this->actingAs($user)
            ->withHeader('X-Household-Id', $householdId)
            ->postJson('/api/journals', [
                'entry_date' => '2027-01-01',
                'lines'      => [
                    ['account_code' => '512000', 'debit'  => 100.00],
                    ['account_code' => '401000', 'credit' => 99.99], // déséquilibre volontaire
                ],
            ]);

        $response->assertStatus(422);
        $this->assertDatabaseMissing('journals', ['household_id' => $householdId]);
        $this->assertSame($before, \App\Modules\Accounting\Models\Journal::count());
    }

    /** [E2E TEST] Précision décimale : 0.1 + 0.2 = 0.3 exactement (pas de flottant). */
    public function test_decimal_precision_no_float_drift(): void
    {
        $user = User::factory()->create(['email' => 'e2e-prec@nexus.local']);
        $householdId = Household::create(['name' => 'E2E TEST Précision'])->id;
        \App\Modules\Workspaces\Models\HouseholdMember::create([
            'household_id' => $householdId, 'user_id' => $user->id, 'role' => 'owner',
        ]);

        // 3 débits de 0.1 vs 1 crédit de 0.3 — en flottant binaire 0.1*3 != 0.3 exactement.
        $response = $this->actingAs($user)
            ->withHeader('X-Household-Id', $householdId)
            ->postJson('/api/journals', [
                'entry_date' => '2027-01-01',
                'lines'      => [
                    ['account_code' => 'A', 'debit'  => 0.1],
                    ['account_code' => 'B', 'debit'  => 0.1],
                    ['account_code' => 'C', 'debit'  => 0.1],
                    ['account_code' => 'D', 'credit' => 0.3],
                ],
            ]);

        $response->assertStatus(201);
        $journal = \App\Modules\Accounting\Models\Journal::find($response->json('data.id'));
        $sumDebit = $journal->lines()->sum('debit');
        $sumCredit = $journal->lines()->sum('credit');
        $this->assertTrue(bccomp((string) $sumDebit, (string) $sumCredit, 4) === 0);
    }

    /** [E2E TEST] Ligne portant à la fois débit et crédit : rejetée. */
    public function test_line_with_both_sides_is_rejected(): void
    {
        $user = User::factory()->create(['email' => 'e2e-both@nexus.local']);
        $householdId = Household::create(['name' => 'E2E TEST Double Face'])->id;
        \App\Modules\Workspaces\Models\HouseholdMember::create([
            'household_id' => $householdId, 'user_id' => $user->id, 'role' => 'owner',
        ]);

        $response = $this->actingAs($user)
            ->withHeader('X-Household-Id', $householdId)
            ->postJson('/api/journals', [
                'entry_date' => '2027-01-01',
                'lines'      => [
                    ['account_code' => 'A', 'debit' => 10, 'credit' => 10],
                    ['account_code' => 'B', 'credit' => 20],
                ],
            ]);

        $response->assertStatus(422);
    }
}