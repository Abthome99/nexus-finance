<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Workspaces\Models\Household;
use App\Modules\Workspaces\Models\HouseholdMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FamilyTest extends TestCase
{
    use RefreshDatabase;

    private function foyer(): array
    {
        $owner = User::factory()->create(['email' => 'e2e-famille@nexus.local', 'name' => 'E2E TEST owner']);
        $household = Household::create(['name' => 'E2E TEST Foyer Famille']);
        HouseholdMember::create([
            'household_id' => $household->id, 'user_id' => $owner->id, 'role' => 'owner',
        ]);

        return [$owner, $household];
    }

    /** [E2E TEST] Liste des membres avec rôles ; invitations = null (honnêteté v1). */
    public function test_member_list(): void
    {
        [$owner, $household] = $this->foyer();

        $response = $this->actingAs($owner)
            ->withHeader('X-Household-Id', $household->id)
            ->getJson('/api/family');

        $response->assertStatus(200);
        $data = $response->json('data');

        $this->assertSame('E2E TEST Foyer Famille', $data['household']['name']);
        $this->assertCount(1, $data['members']);
        $this->assertSame('owner', $data['members'][0]['role']);
        $this->assertNull($data['invitations'], 'v1 : pas d\'invitation par e-mail — doit rester null');
    }

    /** [E2E TEST] Un member simple ne peut pas gérer les rôles (403). */
    public function test_plain_member_cannot_manage_roles(): void
    {
        [$owner, $household] = $this->foyer();

        $simple = User::factory()->create(['email' => 'e2e-membre@nexus.local']);
        $membership = HouseholdMember::create([
            'household_id' => $household->id, 'user_id' => $simple->id, 'role' => 'member',
        ]);

        $other = User::factory()->create(['email' => 'e2e-autre2@nexus.local']);
        $membershipOther = HouseholdMember::create([
            'household_id' => $household->id, 'user_id' => $other->id, 'role' => 'member',
        ]);

        $response = $this->actingAs($simple)
            ->withHeader('X-Household-Id', $household->id)
            ->patchJson("/api/family/members/{$membershipOther->id}/role", ['role' => 'admin']);

        $response->assertStatus(403);
    }

    /** [E2E TEST] Le owner peut promouvoir un member en admin. */
    public function test_owner_can_promote_member(): void
    {
        [$owner, $household] = $this->foyer();

        $simple = User::factory()->create(['email' => 'e2e-membre2@nexus.local']);
        $membership = HouseholdMember::create([
            'household_id' => $household->id, 'user_id' => $simple->id, 'role' => 'member',
        ]);

        $response = $this->actingAs($owner)
            ->withHeader('X-Household-Id', $household->id)
            ->patchJson("/api/family/members/{$membership->id}/role", ['role' => 'admin']);

        $response->assertStatus(200);
        $this->assertSame('admin', $response->json('data.role'));
        $this->assertDatabaseHas('household_members', [
            'id' => $membership->id, 'role' => 'admin',
        ]);
    }

    /** [E2E TEST] Jamais sur soi-même : le owner ne peut pas modifier son propre rôle (403). */
    public function test_cannot_modify_own_role(): void
    {
        [$owner, $household] = $this->foyer();

        $ownMembership = HouseholdMember::where('household_id', $household->id)
            ->where('user_id', $owner->id)->firstOrFail();

        $response = $this->actingAs($owner)
            ->withHeader('X-Household-Id', $household->id)
            ->patchJson("/api/family/members/{$ownMembership->id}/role", ['role' => 'member']);

        $response->assertStatus(403);
    }

    /** [E2E TEST] Owner protégé : impossible de le rétrograder ni de le retirer (403). */
    public function test_owner_is_protected(): void
    {
        [$owner, $household] = $this->foyer();

        $admin = User::factory()->create(['email' => 'e2e-admin@nexus.local']);
        HouseholdMember::create([
            'household_id' => $household->id, 'user_id' => $admin->id, 'role' => 'admin',
        ]);

        $ownerMembership = HouseholdMember::where('household_id', $household->id)
            ->where('user_id', $owner->id)->firstOrFail();

        // L'admin tente de rétrograder le owner → 403.
        $asAdmin = $this->actingAs($admin)
            ->withHeader('X-Household-Id', $household->id)
            ->patchJson("/api/family/members/{$ownerMembership->id}/role", ['role' => 'member']);
        $asAdmin->assertStatus(403);

        // L'admin tente de retirer le owner → 403.
        $asAdmin2 = $this->actingAs($admin)
            ->withHeader('X-Household-Id', $household->id)
            ->delete("/api/family/members/{$ownerMembership->id}");
        $asAdmin2->assertStatus(403);

        // Le owner ne peut pas se retirer lui-même → 403.
        $selfRemove = $this->actingAs($owner)
            ->withHeader('X-Household-Id', $household->id)
            ->delete("/api/family/members/{$ownerMembership->id}");
        $selfRemove->assertStatus(403);
    }

    /** [E2E TEST] Retrait d'un membre simple par le owner : effectif et tracé. */
    public function test_owner_can_remove_plain_member(): void
    {
        [$owner, $household] = $this->foyer();

        $simple = User::factory()->create(['email' => 'e2e-retire@nexus.local']);
        $membership = HouseholdMember::create([
            'household_id' => $household->id, 'user_id' => $simple->id, 'role' => 'member',
        ]);

        $response = $this->actingAs($owner)
            ->withHeader('X-Household-Id', $household->id)
            ->delete("/api/family/members/{$membership->id}");

        $response->assertStatus(200);
        $this->assertDatabaseMissing('household_members', ['id' => $membership->id]);
    }

    /** [E2E TEST] Isolation : un non-membre reçoit 403 sur /api/family. */
    public function test_non_member_gets_403(): void
    {
        [, $household] = $this->foyer();

        $stranger = User::factory()->create(['email' => 'e2e-intrus@nexus.local']);

        $response = $this->actingAs($stranger)
            ->withHeader('X-Household-Id', $household->id)
            ->getJson('/api/family');

        $response->assertStatus(403);
    }
}