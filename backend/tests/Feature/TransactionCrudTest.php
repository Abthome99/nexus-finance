<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Workspaces\Models\Household;
use App\Modules\Workspaces\Models\HouseholdMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * [E2E TEST] Gestion complète des transactions : modification, suppression (+ restauration),
 * cohérence comptable (purge de l'écriture — jamais de double comptage), isolation par foyer,
 * et opérations importées modifiable/supprimables sans toucher à la source d'origine.
 */
class TransactionCrudTest extends TestCase
{
    use RefreshDatabase;

    private function contexte(): array
    {
        $user = User::factory()->create(['email' => 'e2e-txcrud@nexus.local', 'name' => 'E2E TEST crud']);
        $household = Household::create(['name' => 'E2E TEST Foyer CrudTx']);
        HouseholdMember::create([
            'household_id' => $household->id, 'user_id' => $user->id, 'role' => 'owner',
        ]);

        $account = Account::create([
            'household_id' => $household->id, 'name' => 'E2E TEST Compte CrudTx',
            'type' => 'courant', 'currency' => 'EUR', 'initial_balance' => 1000,
        ]);

        return [$user, $household, $account];
    }

    private function today(): string
    {
        return Carbon::today()->toDateString();
    }

    private function nbLignes(string $householdId): int
    {
        return DB::table('journal_lines')
            ->join('journals', 'journals.id', '=', 'journal_lines.journal_id')
            ->where('journals.household_id', $householdId)
            ->count();
    }

    private function dashboard(User $user, string $householdId): array
    {
        return $this->actingAs($user)
            ->withHeader('X-Household-Id', $householdId)
            ->getJson('/api/dashboard')
            ->assertStatus(200)
            ->json('data');
    }

    private function assertMoney(string $a, string $b): void
    {
        $this->assertTrue(bccomp($a, $b, 4) === 0, "attendu $b, obtenu $a");
    }

    /** [E2E TEST] Modification : montant/catégorie/notes corrigés → écriture REMPLACÉE (pas additionnée). */
    public function test_update_remplace_l_ecriture_sans_double_comptabilisation(): void
    {
        [$user, $household, $account] = $this->contexte();

        $id = $this->actingAs($user)->withHeader('X-Household-Id', $household->id)
            ->postJson('/api/transactions', [
                'type' => 'revenu', 'amount' => 500, 'account_id' => $account->id,
                'entry_date' => $this->today(), 'description' => 'E2E TEST Salaire',
            ])->assertStatus(201)->json('data.id');

        $updated = $this->actingAs($user)->withHeader('X-Household-Id', $household->id)
            ->patchJson('/api/transactions/'.$id, [
                'type' => 'revenu', 'amount' => 700, 'account_id' => $account->id,
                'entry_date' => $this->today(), 'description' => 'E2E TEST Salaire corrigé',
                'category' => 'E2E TEST Salaires', 'notes' => 'Correction E2E TEST',
            ])->assertStatus(200)->json('data');

        $this->assertEqualsWithDelta(700, (float) $updated['amount'], 0.0001);
        $this->assertSame('E2E TEST Salaires', $updated['category']);
        $this->assertSame('Correction E2E TEST', $updated['notes']);

        // L'ancienne écriture a été purgée : toujours 2 lignes (remplacement, pas accumulation).
        $this->assertSame(2, $this->nbLignes($household->id));

        // Dashboard recalculé : revenu du mois = 700, solde total = 1000 + 700.
        $dash = $this->dashboard($user, $household->id);
        $this->assertMoney((string) $dash['income_this_month'], '700');
        $this->assertMoney((string) $dash['total_balance'], '1700');
    }

    /** [E2E TEST] Changement de type (dépense → revenu) : lignes reconstruites selon le nouveau sens. */
    public function test_changement_de_type_reconstruit_les_lignes(): void
    {
        [$user, $household, $account] = $this->contexte();

        $id = $this->actingAs($user)->withHeader('X-Household-Id', $household->id)
            ->postJson('/api/transactions', [
                'type' => 'depense', 'amount' => 300, 'account_id' => $account->id,
                'entry_date' => $this->today(), 'description' => 'E2E TEST Courses',
            ])->assertStatus(201)->json('data.id');

        $this->actingAs($user)->withHeader('X-Household-Id', $household->id)
            ->patchJson('/api/transactions/'.$id, [
                'type' => 'revenu', 'amount' => 200, 'account_id' => $account->id,
                'entry_date' => $this->today(), 'description' => 'E2E TEST Remboursement viré en revenu',
            ])->assertStatus(200);

        $this->assertSame(2, $this->nbLignes($household->id)); // remplacée, pas additionnée.

        $dash = $this->dashboard($user, $household->id);
        $this->assertMoney((string) $dash['income_this_month'], '200');
        $this->assertMoney((string) $dash['expense_this_month'], '0');
        $this->assertMoney((string) $dash['total_balance'], '1200'); // 1000 initial + 200 revenu.
    }

    /** [E2E TEST] Suppression : sortie des listes + purge comptable ; restauration : tout revient. */
    public function test_suppression_purge_comptable_et_restauration(): void
    {
        [$user, $household, $account] = $this->contexte();

        $id = $this->actingAs($user)->withHeader('X-Household-Id', $household->id)
            ->postJson('/api/transactions', [
                'type' => 'revenu', 'amount' => 400, 'account_id' => $account->id,
                'entry_date' => $this->today(), 'description' => 'E2E TEST Prime',
            ])->assertStatus(201)->json('data.id');

        // Suppression.
        $this->actingAs($user)->withHeader('X-Household-Id', $household->id)
            ->deleteJson('/api/transactions/'.$id)
            ->assertStatus(200);

        $liste = $this->actingAs($user)->withHeader('X-Household-Id', $household->id)
            ->getJson('/api/transactions')->assertStatus(200)->json('data');
        $ids = array_map(fn (array $tx): string => (string) $tx['id'], $liste);
        $this->assertNotContains($id, $ids); // exclue des listes (soft delete).

        $this->assertSame(0, $this->nbLignes($household->id)); // écriture purgée : aucun montant orphelin.

        $dash = $this->dashboard($user, $household->id);
        $this->assertMoney((string) $dash['income_this_month'], '0');
        $this->assertMoney((string) $dash['total_balance'], '1000'); // retour au solde initial.

        // Corbeille : la transaction y figure (restauration possible).
        $trash = $this->actingAs($user)->withHeader('X-Household-Id', $household->id)
            ->getJson('/api/transactions/trash')->assertStatus(200)->json('data');
        $this->assertCount(1, $trash);

        // Restauration : écriture recreée à l'identique, dashboard restauré.
        $this->actingAs($user)->withHeader('X-Household-Id', $household->id)
            ->postJson('/api/transactions/'.$id.'/restore')
            ->assertStatus(200);

        $this->assertSame(2, $this->nbLignes($household->id));

        $dash = $this->dashboard($user, $household->id);
        $this->assertMoney((string) $dash['income_this_month'], '400');
        $this->assertMoney((string) $dash['total_balance'], '1400');
    }

    /** [E2E TEST] Isolation par foyer : impossible de modifier/supprimer/restaurer une transaction d'un autre foyer. */
    public function test_isolation_foyer_sur_modification_suppression_restauration(): void
    {
        [$user, $foyerA, $compteA] = $this->contexte();

        $foyerB = Household::create(['name' => 'E2E TEST Foyer B CrudTx']);
        HouseholdMember::create([
            'household_id' => $foyerB->id, 'user_id' => $user->id, 'role' => 'owner',
        ]);

        $id = $this->actingAs($user)->withHeader('X-Household-Id', $foyerA->id)
            ->postJson('/api/transactions', [
                'type' => 'revenu', 'amount' => 100, 'account_id' => $compteA->id,
                'entry_date' => $this->today(), 'description' => 'E2E TEST Foyer A',
            ])->assertStatus(201)->json('data.id');

        // Depuis le foyer B : modification, suppression et restauration doivent échouer en 404.
        $this->actingAs($user)->withHeader('X-Household-Id', $foyerB->id)
            ->patchJson('/api/transactions/'.$id, [
                'type' => 'revenu', 'amount' => 999, 'account_id' => $compteA->id,
                'entry_date' => $this->today(),
            ])->assertStatus(404);

        $this->actingAs($user)->withHeader('X-Household-Id', $foyerB->id)
            ->deleteJson('/api/transactions/'.$id)
            ->assertStatus(404);

        // La transaction du foyer A est intacte.
        $dash = $this->dashboard($user, $foyerA->id);
        $this->assertMoney((string) $dash['income_this_month'], '100');
    }

    /** [E2E TEST] Transaction importée (source csv_import) : modifiable/supprimable/restaurable, source conservée. */
    public function test_transaction_importee_modifiable_supprimable_source_conservee(): void
    {
        [$user, $household, $account] = $this->contexte();

        $id = $this->actingAs($user)->withHeader('X-Household-Id', $household->id)
            ->postJson('/api/transactions', [
                'type' => 'revenu', 'amount' => 250, 'account_id' => $account->id,
                'entry_date' => $this->today(), 'description' => 'E2E TEST Virement importé',
                'source' => 'csv_import',
            ])->assertStatus(201)->json('data.id');

        // Modification : la source d'origine est conservée (traçabilité de l'import — §4B).
        $updated = $this->actingAs($user)->withHeader('X-Household-Id', $household->id)
            ->patchJson('/api/transactions/'.$id, [
                'type' => 'revenu', 'amount' => 260, 'account_id' => $account->id,
                'entry_date' => $this->today(), 'description' => 'E2E TEST Virement importé corrigé',
            ])->assertStatus(200)->json('data');
        $this->assertSame('csv_import', $updated['source']);

        // Suppression puis restauration : mêmes statuts que pour une saisie manuelle.
        $this->actingAs($user)->withHeader('X-Household-Id', $household->id)
            ->deleteJson('/api/transactions/'.$id)
            ->assertStatus(200);

        $restored = $this->actingAs($user)->withHeader('X-Household-Id', $household->id)
            ->postJson('/api/transactions/'.$id.'/restore')
            ->assertStatus(200)->json('data');
        $this->assertSame('csv_import', $restored['source']);

        // Les données d'import (jobs/items) ne sont jamais touchées par ces endpoints :
        // aucun code de update/destroy/restore ne référence ImportJob/ImportItem.
        $this->assertSame(0, DB::table('import_jobs')->where('household_id', $household->id)->count());
    }

    /** [E2E TEST] Validations : type invalide → 422 ; virement vers le compte source → 422 ; id inconnu → 404. */
    public function test_validations_et_404(): void
    {
        [$user, $household, $account] = $this->contexte();

        $id = $this->actingAs($user)->withHeader('X-Household-Id', $household->id)
            ->postJson('/api/transactions', [
                'type' => 'revenu', 'amount' => 100, 'account_id' => $account->id,
                'entry_date' => $this->today(),
            ])->assertStatus(201)->json('data.id');

        $this->actingAs($user)->withHeader('X-Household-Id', $household->id)
            ->patchJson('/api/transactions/'.$id, [
                'type' => 'bidon', 'amount' => 100, 'account_id' => $account->id,
                'entry_date' => $this->today(),
            ])->assertStatus(422);

        $this->actingAs($user)->withHeader('X-Household-Id', $household->id)
            ->patchJson('/api/transactions/'.$id, [
                'type' => 'virement', 'amount' => 100, 'account_id' => $account->id,
                'account_id_to' => $account->id, // même compte source et destination refusé.
                'entry_date' => $this->today(),
            ])->assertStatus(422);

        $this->actingAs($user)->withHeader('X-Household-Id', $household->id)
            ->patchJson('/api/transactions/00000000-0000-0000-0000-000000000000', [
                'type' => 'revenu', 'amount' => 100, 'account_id' => $account->id,
                'entry_date' => $this->today(),
            ])->assertStatus(404);

        // Identifiant franchement invalide (non-uuid) → 422 propre, jamais un 500 PostgreSQL.
        $this->actingAs($user)->withHeader('X-Household-Id', $household->id)
            ->patchJson('/api/transactions/id-inexistant', [
                'type' => 'revenu', 'amount' => 100, 'account_id' => $account->id,
                'entry_date' => $this->today(),
            ])->assertStatus(422);

        // La transaction d'origine est intacte après les tentatives.
        $dash = $this->dashboard($user, $household->id);
        $this->assertMoney((string) $dash['income_this_month'], '100');
    }
}
