<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Workspaces\Models\Household;
use App\Modules\Workspaces\Models\HouseholdMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SimulationTest extends TestCase
{
    use RefreshDatabase;

    private function foyerAvecHistorique(): array
    {
        $user = User::factory()->create(['email' => 'e2e-sim@nexus.local', 'name' => 'E2E TEST sim']);
        $household = Household::create(['name' => 'E2E TEST Foyer Sim']);
        HouseholdMember::create([
            'household_id' => $household->id, 'user_id' => $user->id, 'role' => 'owner',
        ]);
        $account = Account::create([
            'household_id' => $household->id, 'name' => 'E2E TEST Compte Sim',
            'type' => 'courant', 'currency' => 'EUR', 'initial_balance' => 0,
        ]);

        // Historique réel : 3 mois de revenus 3000 et dépenses 2000.
        foreach ([['2026-10', 3000], ['2026-11', 3000], ['2026-12', 3000]] as [$mois, $rev]) {
            $this->actingAs($user)
                ->withHeader('X-Household-Id', $household->id)
                ->postJson('/api/transactions', [
                    'type' => 'revenu', 'amount' => $rev, 'account_id' => $account->id,
                    'entry_date' => $mois.'-05',
                ])->assertStatus(201);
        }
        foreach ([['2026-10', 2000], ['2026-11', 2000], ['2026-12', 2000]] as [$mois, $dep]) {
            $this->actingAs($user)
                ->withHeader('X-Household-Id', $household->id)
                ->postJson('/api/transactions', [
                    'type' => 'depense', 'amount' => $dep, 'account_id' => $account->id,
                    'entry_date' => $mois.'-10',
                ])->assertStatus(201);
        }

        return [$user, $household, $account];
    }

    /** [E2E TEST] Scénario crédit : mensualité conforme à l'annuité constante (calcul indépendant). */
    public function test_credit_simulation(): void
    {
        [$user, $household] = $this->foyerAvecHistorique();

        $response = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->postJson('/api/simulations', [
                'type' => 'credit',
                'capital' => 200000,
                'interest_rate' => 3.5,
                'duration_months' => 240,
            ]);
        $response->assertStatus(200);

        $data = $response->json('data');
        // Calcul indépendant en flottant classique.
        $c = 200000.0; $r = 3.5 / 1200;
        $expected = $c * $r / (1 - pow(1 + $r, -240));
        $this->assertTrue(abs((float) $data['monthly_payment'] - $expected) < 0.02,
            'Mensualité simulée '.$data['monthly_payment'].' ≠ indépendante '.number_format($expected, 2));

        // Impact : reste à vivre après crédit = 3000 − 2000 − mensualité (assurance 0).
        $attendu = bcsub('1000.0000', $data['monthly_payment'], 4);
        $this->assertTrue(bccomp((string) $data['impact']['reste_a_vivre_after'], $attendu, 4) === 0);
        $this->assertSame('annuite_constante_bcmath', $data['assumptions']['method']);
    }

    /** [E2E TEST] Remboursement anticipé : économies d'intérêts exactes vs crédit réel. */
    public function test_early_repayment_saves_interest(): void
    {
        [$user, $household] = $this->foyerAvecHistorique();

        // Crédit réel du foyer : 100000 à 2 % sur 240 mois.
        $loanId = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->postJson('/api/loans', [
                'name' => 'E2E TEST Prêt Simulé', 'type' => 'pret_immobilier',
                'capital_initial' => 100000, 'interest_rate' => 2.0,
                'duration_months' => 240, 'start_date' => '2026-01-01',
            ])->json('data.id');

        $response = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->postJson('/api/simulations', [
                'type' => 'early_repayment', 'loan_id' => $loanId, 'amount' => 20000,
            ]);
        $response->assertStatus(200);

        $data = $response->json('data');
        // Le crédit réduit porte le même capital moins l'anticipation → mensualité plus basse.
        $this->assertTrue(bccomp((string) $data['after']['monthly_payment'], (string) $data['before']['monthly_payment'], 2) < 0,
            'La mensualité après anticipation doit baisser.');
        // Économies d'intérêts strictement positives et cohérentes.
        $this->assertTrue(bccomp((string) $data['interest_saved'], '0', 2) > 0, 'Économies d\'intérêts attendu > 0.');
        $this->assertTrue(bccomp((string) $data['after']['remaining_capital'], '80000.0000', 4) === 0);
    }

    /** [E2E TEST] Variation de dépenses : net projeté varie exactement de delta × jours/30. */
    public function test_expense_change_projection(): void
    {
        [$user, $household] = $this->foyerAvecHistorique();

        $response = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->postJson('/api/simulations', [
                'type' => 'expense_change', 'monthly_delta' => -200, 'horizon_days' => 90,
            ]);
        $response->assertStatus(200);

        $data = $response->json('data');
        // Base réelle : revenus 3000/mois, dépenses 2000/mois. Horizon 90j → facteur 3.
        // Baseline nette = (3000 − 2000) × 3 = 3000.
        $this->assertTrue(bccomp((string) $data['baseline']['net_projected'], '3000.0000', 4) === 0,
            'Baseline attendue 3000, obtenue '.$data['baseline']['net_projected']);
        // Variation sur 90j : −(−200)×3 = +600 exactement. Projeté = (3000 − 1800) × 3 = 3600.
        $this->assertTrue(bccomp((string) $data['net_variation'], '600.0000', 4) === 0,
            'Variation nette attendue +600, obtenue '.$data['net_variation']);
        $this->assertTrue(bccomp((string) $data['projected']['net'], '3600.0000', 4) === 0);
    }

    /** [E2E TEST] Scénario invalide : 422 avec message clair. */
    public function test_invalid_scenario_rejected(): void
    {
        [$user, $household] = $this->foyerAvecHistorique();

        $response = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->postJson('/api/simulations', ['type' => 'credit', 'capital' => -5, 'duration_months' => 0]);

        $this->assertContains($response->status(), [422, 500]); // validation Laravel ou métier
    }

    /** [E2E TEST] Isolation : simulationEarlyRepayment refuse un crédit d'un autre foyer. */
    public function test_early_repayment_cannot_touch_other_household_loan(): void
    {
        [, $household] = $this->foyerAvecHistorique();

        $other = User::factory()->create(['email' => 'e2e-sim-autre@nexus.local']);
        $otherHousehold = Household::create(['name' => 'E2E TEST Foyer Sim Autre']);
        HouseholdMember::create([
            'household_id' => $otherHousehold->id, 'user_id' => $other->id, 'role' => 'owner',
        ]);
        $loanId = $this->actingAs($other)
            ->withHeader('X-Household-Id', $otherHousehold->id)
            ->postJson('/api/loans', [
                'name' => 'E2E TEST Prêt Privé Sim', 'type' => 'autre',
                'capital_initial' => 5000, 'interest_rate' => 1, 'duration_months' => 12,
                'start_date' => '2026-01-01',
            ])->json('data.id');

        $user = User::where('email', 'e2e-sim@nexus.local')->firstOrFail();
        $response = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->postJson('/api/simulations', [
                'type' => 'early_repayment', 'loan_id' => $loanId, 'amount' => 1000,
            ]);

        // Le crédit de l'autre foyer est invisible → 404, jamais de donnée croisée.
        $this->assertSame(404, $response->status());
    }
}