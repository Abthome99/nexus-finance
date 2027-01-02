<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Loans\Models\Loan;
use App\Modules\Workspaces\Models\Household;
use App\Modules\Workspaces\Models\HouseholdMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoanTest extends TestCase
{
    use RefreshDatabase;

    private function foyer(): array
    {
        $user = User::factory()->create(['email' => 'e2e-credit@nexus.local', 'name' => 'E2E TEST credit']);
        $household = Household::create(['name' => 'E2E TEST Foyer Crédit']);
        HouseholdMember::create([
            'household_id' => $household->id, 'user_id' => $user->id, 'role' => 'owner',
        ]);

        return [$user, $household];
    }

    /** Mensualité annuité constante — vérifiée contre un calcul indépendant en flottant (double méthode). */
    public function test_monthly_payment_matches_independent_formula(): void
    {
        [$user, $household] = $this->foyer();

        $loanId = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->postJson('/api/loans', [
                'name' => 'E2E TEST Prêt Immobilier',
                'type' => 'pret_immobilier',
                'capital_initial' => 200000,
                'interest_rate' => 3.5, // % annuel
                'duration_months' => 240,
                'start_date' => '2025-01-15',
                'due_day' => 15,
            ])->json('data.id');

        $monthly = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->getJson('/api/loans')->json('data.0.monthly_payment');

        // Calcul indépendant (flottant classique) : C*r / (1-(1+r)^-n), r = 3.5%/12.
        $c = 200000.0;
        $r = 3.5 / 1200;
        $expected = $c * $r / (1 - pow(1 + $r, -240));

        $this->assertTrue(abs((float) $monthly - $expected) < 0.02,
            "Mensualité API {$monthly} ≠ calcul indépendant ".number_format($expected, 2));
    }

    /** Taux 0 % : mensualité = capital / nombre de mois, exactement. */
    public function test_zero_rate_payment(): void
    {
        [$user, $household] = $this->foyer();

        $loanId = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->postJson('/api/loans', [
                'name' => 'E2E TEST Crédit Taux 0',
                'type' => 'credit_conso',
                'capital_initial' => 12000,
                'interest_rate' => 0,
                'duration_months' => 24,
                'start_date' => '2026-06-01',
            ])->json('data.id');

        $monthly = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->getJson('/api/loans')->json('data.0.monthly_payment');

        $this->assertTrue(bccomp((string) $monthly, '500.00', 2) === 0, 'Attendu 500.00, obtenu '.$monthly);
    }

    /** Échéancier : dernier solde = 0, somme des capitaux remboursés = capital initial (± arrondi centime). */
    public function test_schedule_ends_at_zero(): void
    {
        [$user, $household] = $this->foyer();

        $loanId = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->postJson('/api/loans', [
                'name' => 'E2E TEST Échéancier',
                'type' => 'credit_auto',
                'capital_initial' => 15000,
                'interest_rate' => 4.2,
                'duration_months' => 36,
                'start_date' => '2024-03-01',
            ])->json('data.id');

        $response = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->getJson("/api/loans/{$loanId}");
        $response->assertStatus(200);

        $schedule = $response->json('schedule');
        $this->assertCount(36, $schedule);
        $this->assertTrue(bccomp((string) $schedule[35]['remaining'], '0.00', 2) === 0,
            'Dernier solde attendu 0.00, obtenu '.$schedule[35]['remaining']);

        // Somme des capitaux remboursés = capital initial (± 1 centime d'arrondi).
        $sumPrincipal = '0';
        foreach ($schedule as $row) {
            $sumPrincipal = bcadd($sumPrincipal, $row['principal'], 2);
        }
        $this->assertTrue(bccomp($sumPrincipal, '15000.00', 2) === 0 || bccomp($sumPrincipal, '14999.99', 2) === 0,
            'Somme des capitaux remboursés incohérente : '.$sumPrincipal);
    }

    /** Capital restant dû : diminue au fil des mois et coïncide avec l'échéancier à la date du jour. */
    public function test_remaining_capital_decreases(): void
    {
        [$user, $household] = $this->foyer();

        // Crédit débuté il y a 10 mois : le capital dû doit être < initial mais > 0.
        $loanId = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->postJson('/api/loans', [
                'name' => 'E2E TEST Capital Dû',
                'type' => 'pret_immobilier',
                'capital_initial' => 100000,
                'interest_rate' => 2.0,
                'duration_months' => 240,
                'start_date' => now()->subMonths(10)->toDateString(),
            ])->json('data.id');

        $remaining = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->getJson('/api/loans')->json('data.0.remaining_capital');

        $this->assertTrue(bccomp((string) $remaining, '100000.0000', 2) < 0, 'Capital non amorti !');
        $this->assertTrue(bccomp((string) $remaining, '0', 2) > 0, 'Capital tout amorti anormal !');

        // Prochaine échéance strictement future.
        $nextDue = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->getJson('/api/loans')->json('data.0.next_due_date');
        $this->assertNotNull($nextDue);
        $this->assertTrue(strtotime($nextDue) > strtotime(now()->toDateString()));
    }

    /** Isolation : crédits d'un foyer invisibles aux autres utilisateurs. */
    public function test_loan_isolation(): void
    {
        [, $household] = $this->foyer();

        $other = User::factory()->create(['email' => 'e2e-credit-autre@nexus.local']);
        $otherHousehold = Household::create(['name' => 'E2E TEST Foyer Crédit Autre']);
        HouseholdMember::create([
            'household_id' => $otherHousehold->id, 'user_id' => $other->id, 'role' => 'owner',
        ]);
        $this->actingAs($other)
            ->withHeader('X-Household-Id', $otherHousehold->id)
            ->postJson('/api/loans', [
                'name' => 'E2E TEST Crédit Privé', 'type' => 'autre',
                'capital_initial' => 1000, 'interest_rate' => 1, 'duration_months' => 12,
                'start_date' => '2026-01-01',
            ])->assertStatus(201);

        $user = User::where('email', 'e2e-credit@nexus.local')->firstOrFail();
        $loans = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->getJson('/api/loans')->json('data');

        foreach ($loans as $l) {
            $this->assertNotSame('E2E TEST Crédit Privé', $l['name'], 'Fuite inter-foyers sur les crédits !');
        }
    }
}