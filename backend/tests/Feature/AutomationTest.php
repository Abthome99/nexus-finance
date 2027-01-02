<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Automation\Models\AutomationRule;
use App\Modules\Automation\Models\Notification;
use App\Modules\Subscriptions\Models\SubscriptionOccurrence;
use App\Modules\Workspaces\Models\Household;
use App\Modules\Workspaces\Models\HouseholdMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AutomationTest extends TestCase
{
    use RefreshDatabase;

    private function foyer(): array
    {
        $user = User::factory()->create(['email' => 'e2e-auto@nexus.local', 'name' => 'E2E TEST auto']);
        $household = Household::create(['name' => 'E2E TEST Foyer Auto']);
        HouseholdMember::create([
            'household_id' => $household->id, 'user_id' => $user->id, 'role' => 'owner',
        ]);

        return [$user, $household];
    }

    /** [E2E TEST] Déclencheur balance_below : notification interne créée, journal tracé. */
    public function test_balance_below_triggers_notification(): void
    {
        [$user, $household] = $this->foyer();

        $account = Account::create([
            'household_id' => $household->id, 'name' => 'E2E TEST Compte Auto',
            'type' => 'courant', 'currency' => 'EUR', 'initial_balance' => 50,
        ]);

        $ruleId = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->postJson('/api/automations', [
                'name' => 'E2E TEST Alerte Solde Bas',
                'trigger' => 'balance_below',
                'params' => ['threshold' => 100],
                'cooldown_minutes' => 0,
            ])->json('data.id');

        $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->postJson("/api/automations/{$ruleId}/run")
            ->assertStatus(200);

        // Notification INTERNE créée (aucun envoi externe — règle IA locale).
        $notification = Notification::where('household_id', $household->id)->firstOrFail();
        $this->assertStringContainsString('E2E TEST Compte Auto', $notification->message);
        $this->assertSame('warning', $notification->level);

        // Journal d'exécution tracé.
        $this->assertDatabaseHas('automation_runs', [
            'automation_rule_id' => $ruleId,
            'status' => 'triggered',
        ]);
    }

    /** [E2E TEST] Cooldown anti-spam : second run sans cooldown → skipped_cooldown, pas de doublon. */
    public function test_cooldown_prevents_spam(): void
    {
        [$user, $household] = $this->foyer();

        Account::create([
            'household_id' => $household->id, 'name' => 'E2E TEST Compte Auto2',
            'type' => 'courant', 'currency' => 'EUR', 'initial_balance' => 10,
        ]);

        $ruleId = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->postJson('/api/automations', [
                'name' => 'E2E TEST Alerte Cooldown',
                'trigger' => 'balance_below',
                'params' => ['threshold' => 100],
                'cooldown_minutes' => 1440, // cooldown par défaut : anti-spam
            ])->json('data.id');

        $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->postJson("/api/automations/{$ruleId}/run")->assertStatus(200);

        $notificationsAfterFirst = Notification::where('household_id', $household->id)->count();

        // Second run immédiat : cooldown → aucune nouvelle notification.
        $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->postJson("/api/automations/{$ruleId}/run")->assertStatus(200);

        $this->assertSame($notificationsAfterFirst, Notification::where('household_id', $household->id)->count());
        $this->assertDatabaseHas('automation_runs', [
            'automation_rule_id' => $ruleId,
            'status' => 'skipped_cooldown',
        ]);
    }

    /** [E2E TEST] Déclencheur due_date_within_days : échéance proche détectée. */
    public function test_due_date_trigger(): void
    {
        [$user, $household] = $this->foyer();

        $account = Account::create([
            'household_id' => $household->id, 'name' => 'E2E TEST Compte Auto3',
            'type' => 'courant', 'currency' => 'EUR', 'initial_balance' => 0,
        ]);

        // Échéance demain via le module abonnements réel.
        $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->postJson('/api/subscriptions', [
                'name' => 'E2E TEST Abonnement Auto', 'amount' => 12.99,
                'frequency' => 'monthly', 'first_charge' => now()->addDay()->toDateString(),
                'account_id' => $account->id,
            ])->assertStatus(201);

        $ruleId = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->postJson('/api/automations', [
                'name' => 'E2E TEST Rappels Échéances',
                'trigger' => 'due_date_within_days',
                'params' => ['days' => 3],
                'cooldown_minutes' => 0,
            ])->json('data.id');

        $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->postJson("/api/automations/{$ruleId}/run")->assertStatus(200);

        $notification = Notification::where('household_id', $household->id)->firstOrFail();
        $this->assertStringContainsString('E2E TEST Abonnement Auto', $notification->message);
    }

    /** [E2E TEST] Règle inactive : jamais évaluée. */
    public function test_inactive_rule_is_never_evaluated(): void
    {
        [$user, $household] = $this->foyer();

        Account::create([
            'household_id' => $household->id, 'name' => 'E2E TEST Compte Auto4',
            'type' => 'courant', 'currency' => 'EUR', 'initial_balance' => 5,
        ]);

        $ruleId = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->postJson('/api/automations', [
                'name' => 'E2E TEST RègleInactive',
                'trigger' => 'balance_below',
                'params' => ['threshold' => 100],
                'active' => false,
                'cooldown_minutes' => 0,
            ])->json('data.id');

        $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->postJson("/api/automations/{$ruleId}/run")->assertStatus(200);

        $this->assertSame(0, Notification::where('household_id', $household->id)->count());
        $this->assertSame(0, \App\Modules\Automation\Models\AutomationRun::where('automation_rule_id', $ruleId)->count());
    }

    /** [E2E TEST] Notifications : liste + marquage lu (isolation foyer). */
    public function test_notifications_list_and_read(): void
    {
        [$user, $household] = $this->foyer();

        Notification::create([
            'household_id' => $household->id,
            'title' => 'E2E TEST Notif', 'message' => 'Message TEST', 'level' => 'info',
        ]);

        $list = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->getJson('/api/notifications');
        $list->assertStatus(200);
        $this->assertCount(1, $list->json('data'));

        $id = $list->json('data.0.id');
        $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->postJson("/api/notifications/{$id}/read")
            ->assertStatus(200);

        $this->assertTrue(Notification::find($id)->read);
    }

    /** [E2E TEST] Isolation : règles/notifications d'un foyer invisibles aux autres. */
    public function test_automation_isolation(): void
    {
        [, $household] = $this->foyer();

        $other = User::factory()->create(['email' => 'e2e-auto-autre@nexus.local']);
        $otherHousehold = Household::create(['name' => 'E2E TEST Foyer Auto Autre']);
        HouseholdMember::create([
            'household_id' => $otherHousehold->id, 'user_id' => $other->id, 'role' => 'owner',
        ]);
        Notification::create([
            'household_id' => $otherHousehold->id,
            'title' => 'E2E TEST Notif Privée', 'message' => 'Privé TEST', 'level' => 'info',
        ]);

        $user = User::where('email', 'e2e-auto@nexus.local')->firstOrFail();
        $notifications = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->getJson('/api/notifications')->json('data');

        $this->assertCount(0, $notifications, 'Le foyer ici n\'a aucune notification de son propre chef');
        foreach ($notifications as $n) {
            $this->assertNotSame('E2E TEST Notif Privée', $n['title'], 'Fuite inter-foyers sur les notifications !');
        }
    }
}