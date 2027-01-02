<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Workspaces\Models\Household;
use App\Modules\Workspaces\Models\HouseholdMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InvestmentTest extends TestCase
{
    use RefreshDatabase;

    private function foyer(): array
    {
        $user = User::factory()->create(['email' => 'e2e-invest@nexus.local', 'name' => 'E2E TEST invest']);
        $household = Household::create(['name' => 'E2E TEST Foyer Invest']);
        HouseholdMember::create([
            'household_id' => $household->id, 'user_id' => $user->id, 'role' => 'owner',
        ]);

        return [$user, $household];
    }

    /** [E2E TEST] Position + valorisation : plus-value exacte, total d'acquisition décimal. */
    public function test_position_with_valuation(): void
    {
        [$user, $household] = $this->foyer();

        $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->postJson('/api/investments/positions', [
                'symbol' => 'e2e-etf', 'name' => 'E2E TEST ETF Monde', 'kind' => 'etf',
                'quantity' => 10, 'acquisition_price' => 95.50,
                'valuation_source' => 'manual', 'current_value_per_unit' => 102.25,
                'valuation_date' => '2027-01-01',
            ])->assertStatus(201);

        $portfolio = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->getJson('/api/investments/positions')->json();

        $pos = $portfolio['data'][0];
        // 10 × 95.50 = 955.00 acquisitions ; 10 × 102.25 = 1022.50 valorisation ; PV = +67.50
        $this->assertTrue(bccomp((string) $pos['acquisition_cost'], '955.0000', 4) === 0);
        $this->assertTrue(bccomp((string) $pos['valuation'], '1022.5000', 4) === 0);
        $this->assertTrue(bccomp((string) $pos['pl_value'], '67.5000', 4) === 0, 'PV attendue 67.50, obtenue '.$pos['pl_value']);
        $this->assertTrue($portfolio['valuation_available']);
    }

    /** [E2E TEST] Sans valorisation : total_valuation = null (jamais inventée — règle honnêteté). */
    public function test_without_valuation_total_is_null(): void
    {
        [$user, $household] = $this->foyer();

        $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->postJson('/api/investments/positions', [
                'symbol' => 'E2E-ACT', 'kind' => 'action',
                'quantity' => 5, 'acquisition_price' => 200,
                'valuation_source' => 'manual',
            ])->assertStatus(201);

        $portfolio = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->getJson('/api/investments/positions')->json();

        $this->assertNull($portfolio['total_valuation']);
        $this->assertFalse($portfolio['valuation_available']);
        $this->assertNull($portfolio['data'][0]['pl_value']);
    }

    /** [E2E TEST] Moins-value : PV négative exacte. */
    public function test_negative_pl_value(): void
    {
        [$user, $household] = $this->foyer();

        $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->postJson('/api/investments/positions', [
                'symbol' => 'E2E-OBL', 'kind' => 'obligation',
                'quantity' => 4, 'acquisition_price' => 100,
                'valuation_source' => 'estimated', 'current_value_per_unit' => 97.50,
            ])->assertStatus(201);

        $pos = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->getJson('/api/investments/positions')->json('data.0');

        // 4×100 = 400 acquisitions ; 4×97.50 = 390 valorisation ; PV = −10.00
        $this->assertTrue(bccomp((string) $pos['pl_value'], '-10.0000', 4) === 0);
    }

    /** [E2E TEST] Isolation : positions d'un foyer invisibles aux autres. */
    public function test_investment_isolation(): void
    {
        [, $household] = $this->foyer();

        $other = User::factory()->create(['email' => 'e2e-invest-autre@nexus.local']);
        $otherHousehold = Household::create(['name' => 'E2E TEST Foyer Invest Autre']);
        HouseholdMember::create([
            'household_id' => $otherHousehold->id, 'user_id' => $other->id, 'role' => 'owner',
        ]);
        $this->actingAs($other)
            ->withHeader('X-Household-Id', $otherHousehold->id)
            ->postJson('/api/investments/positions', [
                'symbol' => 'PRIVE', 'kind' => 'action', 'quantity' => 1,
                'acquisition_price' => 42, 'valuation_source' => 'manual',
            ])->assertStatus(201);

        $user = User::where('email', 'e2e-invest@nexus.local')->firstOrFail();
        $positions = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->getJson('/api/investments/positions')->json('data');

        foreach ($positions as $p) {
            $this->assertNotSame('PRIVE', $p['symbol'], 'Fuite inter-foyers sur les investissements !');
        }
    }
}