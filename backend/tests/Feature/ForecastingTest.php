<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Forecasts\Models\DetectedRecurrence;
use App\Modules\Savings\Models\SavingsContribution;
use App\Modules\Savings\Models\SavingsGoal;
use App\Modules\Transactions\Models\Transaction;
use App\Modules\Workspaces\Models\Household;
use App\Modules\Workspaces\Models\HouseholdMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * [E2E TEST] Rubrique « Prévisions » : projections de solde par compte (§1) avec détection de
 * découverts, fiabilité + historique insuffisant (§9), revenus récurrents vs ponctuels (§2),
 * dépenses fixes/variables + prélèvements à venir (§3), épargne (§5), alertes (§7), et
 * DÉTECTION + CRUD des récurrences sans jamais créer de transaction (§4). Données TEST E2E.TEST.
 */
class ForecastingTest extends TestCase
{
    use RefreshDatabase;

    private function foyer(string $tag = 'F1'): array
    {
        $user = User::factory()->create(['email' => 'e2e-forecast-' . $tag . '@nexus.local', 'name' => 'E2E.TEST forecast ' . $tag]);
        $household = Household::create(['name' => 'E2E.TEST Foyer Forecast ' . $tag]);
        HouseholdMember::create(['household_id' => $household->id, 'user_id' => $user->id, 'role' => 'owner']);

        return [$user, $household];
    }

    private function account(Household $h, string $name, string $type = 'courant', float $initial = 0): Account
    {
        return Account::create([
            'household_id' => $h->id, 'name' => 'E2E.TEST ' . $name,
            'type' => $type, 'currency' => 'EUR', 'initial_balance' => $initial,
        ]);
    }

    private function tx(User $user, string $householdId, array $body): void
    {
        $this->actingAs($user)->withHeader('X-Household-Id', $householdId)
            ->postJson('/api/transactions', $body)->assertStatus(201);
    }

    private function overview(User $user, string $householdId, string $query = ''): array
    {
        return $this->actingAs($user)->withHeader('X-Household-Id', $householdId)
            ->getJson('/api/forecasts/overview' . ($query ? '?' . $query : ''))->assertStatus(200)->json('data');
    }

    private function assertMoney(string $a, string $b, string $msg = ''): void
    {
        $this->assertTrue(bccomp($a, $b, 4) === 0, ($msg !== '' ? $msg . ' — ' : '') . "attendu $b, obtenu $a");
    }

    // §1 + §7 : projections par compte, horizons 7/15/30/60/90, découverts détectés, réel vs estimation.
    public function test_per_account_projection_with_overdraft(): void
    {
        [$user, $h] = $this->foyer('overdraft');
        // Compte déjà à découvert (solde initial négatif) → projection négative à tous horizons.
        $acc = $this->account($h, 'Compte Decouvert', 'courant', -500);

        $data = $this->overview($user, $h->id);
        $projection = collect($data['accounts_projection'])->firstWhere('account_id', $acc->id);
        $this->assertNotNull($projection, 'le compte projeté est présent');

        // Horizons §1 incluent 15 jours (nouveauté vs l'ancien service 7/30/60/90).
        $horizons = array_map(fn ($p) => $p['horizon_days'], $projection['projections']);
        $this->assertEquals([7, 15, 30, 60, 90], $horizons, 'horizons §1 complets');

        foreach ($projection['projections'] as $p) {
            $this->assertSame('forecast', $p['nature'], 'estimation distinguée du réel (§8/§9)');
            // Invariant : overdraft cohérent avec le signe du solde projeté (détection découverts §1/§7).
            $this->assertSame(bccomp($p['projected_balance'], '0', 4) < 0, $p['overdraft'], 'overdraft = solde projeté < 0');
        }
        $this->assertTrue($projection['projections'][0]['overdraft'], 'découvert détecté sur un solde négatif');
        $this->assertSame('real', $projection['nature'], 'solde actuel = réelle constaté');

        // Alerte de découvert présente (§7).
        $types = array_map(fn ($a) => $a['type'], $data['alerts']);
        $this->assertContains('decouvert', $types, 'alerte risque de découvert (§7)');
    }

    // §9 : historique insuffant → fiabilité faible + message explicite (rien d'inventé).
    public function test_reliability_signals_insufficient_history(): void
    {
        [$user, $h] = $this->foyer('reliab');
        $acc = $this->account($h, 'Compte Recent', 'courant', 100);
        // Une seule transaction ce mois → 1 mois d'historique < seuil de fiabilité.
        $this->tx($user, $h->id, ['type' => 'revenu', 'amount' => 1000, 'account_id' => $acc->id, 'entry_date' => Carbon::today()->toDateString()]);

        $data = $this->overview($user, $h->id);
        $this->assertTrue($data['reliability']['insufficient_history'], 'historique insuffisant signalé (§9)');
        $this->assertSame('faible', $data['reliability']['level']);
        $this->assertNotNull($data['reliability']['message'], 'message de prudence fourni');
    }

    // §2 : revenus stables récurrents vs ponctuels (pas de récurrence sans justification).
    public function test_income_forecast_distinguishes_recurring(): void
    {
        [$user, $h] = $this->foyer('income');
        $acc = $this->account($h, 'Compte Income', 'courant', 0);

        // Salaire répété sur 4 mois (écart-type faible → récurrent justifié).
        for ($i = 3; $i >= 0; $i--) {
            $this->tx($user, $h->id, ['type' => 'revenu', 'amount' => 2000, 'account_id' => $acc->id, 'entry_date' => Carbon::today()->copy()->subMonths($i)->toDateString(), 'category' => 'E2E.TEST Salaire']);
        }

        $data = $this->overview($user, $h->id);
        $inc = $data['income_forecast'];
        $this->assertTrue($inc['is_recurring'], 'revenu stable détecté récurrent (§2)');
        $this->assertMoney((string) $inc['recurring_income'], '2000.0000', 'revenu récurrent = moyenne réelle');
        $this->assertCount(3, $inc['three_months'], 'prévision sur 3 mois prochains');
    }

    // §5 : projection d'épargne depuis contributions + capacité mensuelle réelles.
    public function test_savings_projection(): void
    {
        [$user, $h] = $this->foyer('savings');
        $goal = SavingsGoal::create(['household_id' => $h->id, 'name' => 'E2E.TEST Epargne', 'target_amount' => 5000, 'status' => 'active']);
        SavingsContribution::create(['savings_goal_id' => $goal->id, 'type' => 'deposit', 'amount' => 800, 'contribution_date' => Carbon::today()->toDateString()]);

        $data = $this->overview($user, $h->id);
        $sav = $data['savings_projection'];
        $this->assertMoney((string) $sav['current_savings'], '800.0000', 'épargne actuelle = contributions réelles');
        $this->assertCount(3, $sav['three_months'], 'projection sur 3 mois');
        $this->assertSame('forecast', $sav['nature']);
    }

    // §4 : détection + CRUD des récurrences SANS créer de transaction + garde UUID + isolation.
    public function test_recurrence_detection_and_crud(): void
    {
        [$user, $h] = $this->foyer('recurr');
        $acc = $this->account($h, 'Compte Recurr', 'courant', 0);

        // Dépense mensuelle répétée (même catégorie+montant, ~30 jours d'écart) → détectable.
        for ($i = 2; $i >= 0; $i--) {
            $this->tx($user, $h->id, ['type' => 'depense', 'amount' => 50, 'account_id' => $acc->id, 'entry_date' => Carbon::today()->copy()->subMonths($i)->toDateString(), 'category' => 'E2E.TEST Abonnement']);
        }
        $txBefore = Transaction::where('household_id', $h->id)->count();

        // Détection.
        $detect = $this->actingAs($user)->withHeader('X-Household-Id', $h->id)
            ->postJson('/api/forecasts/recurrences/detect')->assertStatus(200)->json('data');
        $this->assertGreaterThanOrEqual(1, $detect['detected'], 'au moins une récurrence détectée (§4)');

        // La détection N'A JAMAIS créé de transaction réelle (§4 règle absolue).
        $this->assertSame($txBefore, Transaction::where('household_id', $h->id)->count(), 'aucune transaction créée par la détection');

        // Liste : récurrence présente, statut detected, fiabilité fournie.
        $list = $this->actingAs($user)->withHeader('X-Household-Id', $h->id)
            ->getJson('/api/forecasts/recurrences')->assertStatus(200)->json('data');
        $item = collect($list)->firstWhere('kind', 'depense');
        $this->assertNotNull($item, 'récurrence de type dépense détectée');
        $this->assertSame('detected', $item['status']);
        $this->assertNotNull($item['confidence'], 'fiabilité calculée (§9)');

        // Confirmation (changement de statut) — ne crée pas davantage de transactions.
        $confirmed = $this->actingAs($user)->withHeader('X-Household-Id', $h->id)
            ->patchJson('/api/forecasts/recurrences/' . $item['id'], ['status' => 'confirmed'])->assertStatus(200)->json('data');
        $this->assertSame('confirmed', $confirmed['status']);
        $this->assertSame($txBefore, Transaction::where('household_id', $h->id)->count(), 'confirmer ne crée pas de transaction');

        // Garde UUID → 422 (jamais 500) sur identifiant non-uuid.
        $this->actingAs($user)->withHeader('X-Household-Id', $h->id)
            ->patchJson('/api/forecasts/recurrences/pas-un-uuid', ['status' => 'confirmed'])->assertStatus(422);

        // Suppression SOFT → exclue de la liste (mais conservée en base, restaurable).
        $this->actingAs($user)->withHeader('X-Household-Id', $h->id)
            ->deleteJson('/api/forecasts/recurrences/' . $item['id'])->assertStatus(200);
        $afterList = $this->actingAs($user)->withHeader('X-Household-Id', $h->id)
            ->getJson('/api/forecasts/recurrences')->assertStatus(200)->json('data');
        $this->assertNull(collect($afterList)->firstWhere('id', $item['id']), 'récurrence supprimée exclue de la liste');
        $this->assertNotNull(DetectedRecurrence::withTrashed()->find($item['id']), 'ligne conservée (soft delete, restaurable)');
    }

    // §9 + isolation : les projections d'un foyer n'exposent jamais les données d'un autre.
    public function test_overview_isolation(): void
    {
        [$userA, $hA] = $this->foyer('isoA');
        $accA = $this->account($hA, 'Compte Iso A', 'courant', 1000);

        [$userB] = $this->foyer('isoB');
        $hB = Household::create(['name' => 'E2E.TEST Foyer Forecast isoB']);
        HouseholdMember::create(['household_id' => $hB->id, 'user_id' => $userB->id, 'role' => 'owner']);
        $this->account($hB, 'Compte Iso B', 'courant', 9999);

        $data = $this->overview($userA, $hA->id);
        $names = array_map(fn ($a) => $a['name'], $data['accounts_projection']);
        foreach ($names as $n) {
            $this->assertStringNotContainsString('Iso B', $n, 'fuite inter-foyers dans les projections !');
        }
    }
}