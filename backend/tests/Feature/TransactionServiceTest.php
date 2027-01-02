<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Transactions\Models\Transaction;
use App\Modules\Workspaces\Models\Household;
use App\Modules\Workspaces\Models\HouseholdMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TransactionServiceTest extends TestCase
{
    use RefreshDatabase;

    private function foyerAvecComptes(): array
    {
        $user = User::factory()->create(['email' => 'e2e-tx@nexus.local', 'name' => 'E2E TEST tx']);
        $household = Household::create(['name' => 'E2E TEST Foyer TX']);
        HouseholdMember::create([
            'household_id' => $household->id, 'user_id' => $user->id, 'role' => 'owner',
        ]);

        $courant = Account::create([
            'household_id' => $household->id, 'name' => 'E2E TEST Compte Courant',
            'type' => 'courant', 'currency' => 'EUR', 'initial_balance' => 1000,
        ]);
        $epargne = Account::create([
            'household_id' => $household->id, 'name' => 'E2E TEST Compte Épargne',
            'type' => 'epargne', 'currency' => 'EUR', 'initial_balance' => 500,
        ]);

        return [$user, $household, $courant, $epargne];
    }

    /** [E2E TEST] Revenu : solde du compte augmente exactement du montant (décimal). */
    public function test_income_increases_account_balance(): void
    {
        [$user, $household, $courant] = $this->foyerAvecComptes();

        $response = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->postJson('/api/transactions', [
                'type' => 'revenu', 'amount' => 2500.75,
                'account_id' => $courant->id, 'entry_date' => '2027-01-15',
                'description' => 'E2E TEST Salaire',
            ]);

        $response->assertStatus(201);
        $this->assertDatabaseHas('transactions', [
            'household_id' => $household->id, 'type' => 'revenu', 'amount' => 2500.75,
        ]);

        // Solde via l'API comptes : 1000 + 2500.75 = 3500.75 exactement.
        $accounts = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->getJson('/api/accounts')->json('data');

        $line = collect($accounts)->firstWhere('id', $courant->id);
        $this->assertTrue(bccomp((string) $line['balance'], '3500.7500', 4) === 0, 'Solde attendu 3500.75, obtenu '.$line['balance']);
    }

    /** [E2E TEST] Dépense : solde diminue exactement. */
    public function test_expense_decreases_account_balance(): void
    {
        [$user, $household, $courant] = $this->foyerAvecComptes();

        $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->postJson('/api/transactions', [
                'type' => 'depense', 'amount' => 49.90,
                'account_id' => $courant->id, 'entry_date' => '2027-01-20',
            ])->assertStatus(201);

        $accounts = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->getJson('/api/accounts')->json('data');

        $line = collect($accounts)->firstWhere('id', $courant->id);
        $this->assertTrue(bccomp((string) $line['balance'], '950.1000', 4) === 0, 'Solde attendu 950.10, obtenu '.$line['balance']);
    }

    /** [E2E TEST] Virement interne : les deux comptes bougent, AUCUN revenu/dépense créé (règle absolue). */
    public function test_internal_transfer_is_neutral(): void
    {
        [$user, $household, $courant, $epargne] = $this->foyerAvecComptes();

        $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->postJson('/api/transactions', [
                'type' => 'virement', 'amount' => 200,
                'account_id' => $courant->id, 'account_id_to' => $epargne->id,
                'entry_date' => '2027-01-10',
            ])->assertStatus(201);

        $accounts = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->getJson('/api/accounts')->json('data');

        $c = collect($accounts)->firstWhere('id', $courant->id);
        $e = collect($accounts)->firstWhere('id', $epargne->id);
        $this->assertTrue(bccomp((string) $c['balance'], '800.0000', 4) === 0, 'Courant attendu 800, obtenu '.$c['balance']);
        $this->assertTrue(bccomp((string) $e['balance'], '700.0000', 4) === 0, 'Épargne attendu 700, obtenu '.$e['balance']);

        // Aucun compte de résultat touché : les seules lignes PL sont absentes des soldes des comptes.
        $txs = Transaction::where('household_id', $household->id)->get();
        $this->assertCount(1, $txs);
        $this->assertSame('virement', $txs[0]->type);
    }

    /** [E2E TEST] Virement sans destination distincte : rejeté 422. */
    public function test_transfer_without_distinct_destination_is_rejected(): void
    {
        [$user, $household, $courant] = $this->foyerAvecComptes();

        $response = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->postJson('/api/transactions', [
                'type' => 'virement', 'amount' => 50,
                'account_id' => $courant->id, 'account_id_to' => $courant->id,
                'entry_date' => '2027-01-10',
            ]);

        $response->assertStatus(422);
    }

    /** [E2E TEST] Traçabilité : chaque transaction est liée à sa ligne comptable (journal_line_id non nul). */
    public function test_transaction_is_linked_to_its_journal_line(): void
    {
        [$user, $household, $courant] = $this->foyerAvecComptes();

        $response = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->postJson('/api/transactions', [
                'type' => 'depense', 'amount' => 12.34,
                'account_id' => $courant->id, 'entry_date' => '2027-01-05',
            ]);

        $response->assertStatus(201);
        $this->assertDatabaseHas('transactions', [
            'household_id' => $household->id,
            'journal_line_id' => $response->json('data.journal_line_id'),
        ]);
        $this->assertNotNull($response->json('data.journal_line_id'));
    }

    /** [E2E TEST] Isolation : un foyer ne voit jamais les transactions d'un autre foyer. */
    public function test_household_isolation_on_transactions(): void
    {
        [$user, $household, $courant] = $this->foyerAvecComptes();

        // Un autre utilisateur crée son propre foyer avec une transaction.
        $other = User::factory()->create(['email' => 'e2e-autre@nexus.local']);
        $otherHousehold = Household::create(['name' => 'E2E TEST Foyer Autre']);
        HouseholdMember::create([
            'household_id' => $otherHousehold->id, 'user_id' => $other->id, 'role' => 'owner',
        ]);
        $otherAccount = Account::create([
            'household_id' => $otherHousehold->id, 'name' => 'E2E TEST Compte Autre',
            'type' => 'courant', 'currency' => 'EUR', 'initial_balance' => 0,
        ]);
        $this->actingAs($other)
            ->withHeader('X-Household-Id', $otherHousehold->id)
            ->postJson('/api/transactions', [
                'type' => 'revenu', 'amount' => 999, 'account_id' => $otherAccount->id, 'entry_date' => '2027-01-01',
            ])->assertStatus(201);

        // Le premier foyer ne doit PAS voir la transaction de l'autre.
        $txs = $this->actingAs($user)
            ->withHeader('X-Household-Id', $household->id)
            ->getJson('/api/transactions')->json('data');

        foreach ($txs as $tx) {
            $this->assertNotSame(999.0, (float) $tx['amount'], 'Fuite inter-foyers détectée !');
        }
    }
}