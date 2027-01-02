<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Projects\Models\Project;
use App\Modules\Transactions\Models\Transaction;
use App\Modules\Workspaces\Models\Household;
use App\Modules\Workspaces\Models\HouseholdMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProjectTest extends TestCase
{
    use RefreshDatabase;

    private function foyer(): array
    {
        $user = User::factory()->create(['email' => 'e2e-projets@nexus.local', 'name' => 'E2E TEST projets']);
        $household = Household::create(['name' => 'E2E TEST Foyer Projets']);
        HouseholdMember::create([
            'household_id' => $household->id, 'user_id' => $user->id, 'role' => 'owner',
        ]);

        return [$user, $household];
    }

    private function createProject(User $user, string $householdId, array $body = []): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($user)
            ->withHeader('X-Household-Id', $householdId)
            ->postJson('/api/projects', array_merge([
                'name' => 'E2E TEST Rénovation maison',
                'kind' => 'immobilier',
                'priority' => 'haute',
            ], $body));
    }

    /** [E2E TEST] CRUD complet : création validée, détail (tâches/progression/budget), mise à jour, suppression. */
    public function test_project_crud_roundtrip(): void
    {
        [$user, $household] = $this->foyer();

        $response = $this->createProject($user, $household->id, [
            'description' => 'E2E TEST toiture + façade',
            'budget_total' => '25000.50',
            'tags' => ['maison', 'travaux'],
            'color' => '#22d3ee',
            'start_date' => '2027-02-01',
            'end_date' => '2027-06-30',
        ]);
        $response->assertStatus(201);
        $id = $response->json('data.id');
        $this->assertSame('E2E TEST Rénovation maison', $response->json('data.name'));
        $this->assertSame('planifie', $response->json('data.status')); // statut par défaut
        $this->assertSame('25000.5000', $response->json('data.budget_total')); // décimal 4 decimales, jamais flottant
        $this->assertSame(['maison', 'travaux'], $response->json('data.tags'));

        // Détail : structure complète (tâches vides + progression + budget honnête sans prévision dépensée)
        $show = $this->actingAs($user)->withHeader('X-Household-Id', $household->id)->getJson("/api/projects/{$id}");
        $show->assertStatus(200);
        $this->assertSame([], $show->json('tasks'));
        $this->assertSame('0.00', $show->json('progress.percent'));
        $this->assertSame('25000.5000', $show->json('budget.planned'));
        $this->assertSame('0.0000', $show->json('budget.spent'));

        // Mise à jour : passage en cours + budget révisé
        $update = $this->actingAs($user)->withHeader('X-Household-Id', $household->id)
            ->patchJson("/api/projects/{$id}", ['status' => 'en_cours', 'budget_total' => '30000']);
        $update->assertStatus(200);
        $this->assertSame('en_cours', $update->json('data.status'));
        $this->assertSame('30000.0000', $update->json('data.budget_total'));

        // Suppression : message + projet absent de l'index
        $delete = $this->actingAs($user)->withHeader('X-Household-Id', $household->id)->deleteJson("/api/projects/{$id}");
        $delete->assertStatus(200);
        $index = $this->actingAs($user)->withHeader('X-Household-Id', $household->id)->getJson('/api/projects');
        $this->assertCount(0, $index->json('data'));
    }

    /** [E2E TEST] Validation stricte : enums fermés, montant négatif refusé, couleur hex malformée. */
    public function test_project_validation_is_strict(): void
    {
        [$user, $household] = $this->foyer();

        $this->createProject($user, $household->id, ['status' => 'inconnu'])->assertStatus(422);
        $this->createProject($user, $household->id, ['kind' => 'bidon'])->assertStatus(422);
        $this->createProject($user, $household->id, ['budget_total' => '-5'])->assertStatus(422);
        $this->createProject($user, $household->id, ['color' => 'rouge'])->assertStatus(422);
        $this->createProject($user, $household->id, ['name' => str_repeat('a', 151)])->assertStatus(422);
    }

    /** [E2E TEST] Isolation inter-foyers : invisibilité, 404 sur accès croisé, rattachement transaction refusé. */
    public function test_projects_are_isolated_between_households(): void
    {
        [$userA, $householdA] = $this->foyer();

        $userB = User::factory()->create(['email' => 'e2e-projets-b@nexus.local', 'name' => 'E2E TEST projets B']);
        $householdB = Household::create(['name' => 'E2E TEST Foyer B']);
        HouseholdMember::create(['household_id' => $householdB->id, 'user_id' => $userB->id, 'role' => 'owner']);

        $response = $this->createProject($userA, $householdA->id);
        $idA = $response->json('data.id');

        // Le foyer B ne voit pas le projet A
        $indexB = $this->actingAs($userB)->withHeader('X-Household-Id', $householdB->id)->getJson('/api/projects');
        $indexB->assertStatus(200);
        $this->assertCount(0, $indexB->json('data'));

        // Accès croisé direct → 404 (pas de fuite par ID)
        $this->actingAs($userB)->withHeader('X-Household-Id', $householdB->id)->getJson("/api/projects/{$idA}")->assertStatus(404);
        $this->actingAs($userB)->withHeader('X-Household-Id', $householdB->id)->patchJson("/api/projects/{$idA}", ['status' => 'pause'])->assertStatus(404);

        // Tenter de rattacher une transaction du foyer B au projet A → refusé (le projet n'existe pas pour B)
        $accountB = Account::create([
            'household_id' => $householdB->id, 'name' => 'E2E TEST Compte B',
            'type' => 'courant', 'currency' => 'EUR', 'initial_balance' => 1000,
        ]);
        $tx = $this->actingAs($userB)->withHeader('X-Household-Id', $householdB->id)->postJson('/api/transactions', [
            'type' => 'depense', 'amount' => '10', 'account_id' => $accountB->id,
            'entry_date' => '2027-01-02', 'project_id' => $idA,
        ]);
        $tx->assertStatus(422);
        $this->assertStringContainsString('Projet introuvable dans ce foyer', $tx->json('message'));
    }

    /** [E2E TEST] Archivage : exclu de l'index par défaut, visible avec include_archived, filtre par statut. */
    public function test_archive_is_excluded_by_default(): void
    {
        [$user, $household] = $this->foyer();

        $id = $this->createProject($user, $household->id)->json('data.id');
        $this->actingAs($user)->withHeader('X-Household-Id', $household->id)->patchJson("/api/projects/{$id}", ['status' => 'archive']);

        $default = $this->actingAs($user)->withHeader('X-Household-Id', $household->id)->getJson('/api/projects');
        $this->assertCount(0, $default->json('data'));

        $withArchived = $this->actingAs($user)->withHeader('X-Household-Id', $household->id)->getJson('/api/projects?include_archived=1');
        $this->assertCount(1, $withArchived->json('data'));

        $byStatus = $this->actingAs($user)->withHeader('X-Household-Id', $household->id)->getJson('/api/projects?status=archive');
        $this->assertCount(1, $byStatus->json('data'));
        $this->assertSame('archive', $byStatus->json('data.0.status'));
    }

    /** [E2E TEST] Duplication : métadonnées + tâches copiées (remises à faire) ; JAMAIS transactions ni état réalisé. */
    public function test_duplicate_copies_structure_not_financial_state(): void
    {
        [$user, $household] = $this->foyer();
        [$user2] = $this->secondMember($household);

        $id = $this->createProject($user, $household->id, ['budget_total' => '5000'])->json('data.id');

        // Tâches : une faite (avec horodatage serveur), une en cours
        $t1 = $this->actingAs($user)->withHeader('X-Household-Id', $household->id)
            ->postJson("/api/projects/{$id}/tasks", ['title' => 'E2E TEST Devis toiture', 'status' => 'fait'])->json('data.id');
        $this->actingAs($user)->withHeader('X-Household-Id', $household->id)
            ->postJson("/api/projects/{$id}/tasks", ['title' => 'E2E TEST Travaux façade', 'status' => 'en_cours']);

        // Dépense réelle rattachée au projet original
        $account = Account::create([
            'household_id' => $household->id, 'name' => 'E2E TEST Compte Projets',
            'type' => 'courant', 'currency' => 'EUR', 'initial_balance' => 10000,
        ]);
        $this->actingAs($user)->withHeader('X-Household-Id', $household->id)->postJson('/api/transactions', [
            'type' => 'depense', 'amount' => '1200.50', 'account_id' => $account->id,
            'entry_date' => '2027-01-02', 'description' => 'E2E TEST Acompte toiture', 'project_id' => $id,
        ])->assertStatus(201);

        // Duplication
        $dup = $this->actingAs($user)->withHeader('X-Household-Id', $household->id)->postJson("/api/projects/{$id}/duplicate");
        $dup->assertStatus(201);
        $dupId = $dup->json('data.id');
        $this->assertNotSame($id, $dupId);
        $this->assertStringContainsString('(copie)', $dup->json('data.name'));
        $this->assertSame('planifie', $dup->json('data.status')); // repart du cycle
        $this->assertSame('5000.0000', $dup->json('data.budget_total')); // prévision copiée

        $showDup = $this->actingAs($user)->withHeader('X-Household-Id', $household->id)->getJson("/api/projects/{$dupId}");
        $tasks = $showDup->json('tasks');
        $this->assertCount(2, $tasks);
        foreach ($tasks as $t) {
            $this->assertSame('a_faire', $t['status']); // jamais recopier l'état réalisé
            $this->assertNull($t['completed_at']);
        }
        // La copie n'a AUCUNE dépense réalisée : le budget spent reste 0 (pas de double comptabilisation)
        $this->assertSame('0.0000', $showDup->json('budget.spent'));

        // L'original conserve son état et sa dépense
        $showOrig = $this->actingAs($user)->withHeader('X-Household-Id', $household->id)->getJson("/api/projects/{$id}");
        $this->assertSame('1200.5000', $showOrig->json('budget.spent'));
        $statuses = array_column($showOrig->json('tasks'), 'status');
        $this->assertContains('fait', $statuses);
    }

    private function secondMember(Household $household): array
    {
        $user2 = User::factory()->create(['email' => 'e2e-projets-m2@nexus.local', 'name' => 'E2E TEST membre 2']);
        HouseholdMember::create(['household_id' => $household->id, 'user_id' => $user2->id, 'role' => 'member']);

        return [$user2];
    }

    /** [E2E TEST] Progression + retard : pourcentage bcmath exact, détection des échéances passées. */
    public function test_progress_and_overdue_are_exact(): void
    {
        [$user, $household] = $this->foyer();
        $id = $this->createProject($user, $household->id)->json('data.id');

        $yesterday = now()->subDay()->toDateString();
        $tomorrow = now()->addDay()->toDateString();

        // 4 tâches : 2 faites, 1 en retard (échéance passée), 1 à faire future
        foreach ([['fait', null], ['fait', null], ['en_cours', $yesterday], ['a_faire', $tomorrow]] as [$status, $due]) {
            $body = ['title' => 'E2E TEST Tâche progression', 'status' => $status];
            if ($due !== null) {
                $body['due_date'] = $due;
            }
            $this->actingAs($user)->withHeader('X-Household-Id', $household->id)->postJson("/api/projects/{$id}/tasks", $body);
        }

        $show = $this->actingAs($user)->withHeader('X-Household-Id', $household->id)->getJson("/api/projects/{$id}");
        $this->assertSame(4, $show->json('progress.total'));
        $this->assertSame(2, $show->json('progress.done'));
        $this->assertSame('50.00', $show->json('progress.percent')); // bcmath exact, pas de dérive flottante
        $this->assertSame(1, $show->json('progress.overdue'));

        // Horodatage de complétion posé côté serveur (pas accepté du client)
        $taskFait = collect($show->json('tasks'))->firstWhere('status', 'fait');
        $this->assertNotNull($taskFait['completed_at']);
        $clientSpoof = $this->actingAs($user)->withHeader('X-Household-Id', $household->id)
            ->patchJson("/api/projects/{$id}/tasks/{$taskFait['id']}", ['status' => 'fait', 'completed_at' => '2020-01-01T00:00:00']);
        $this->assertNotSame('2020-01-01T00:00:00', substr((string) $clientSpoof->json('data.completed_at'), 0, 4));
    }

    /** [E2E TEST] Budget réel vs prévisionnel : seuils 50/75/90 + dépassement, virements exclus par construction. */
    public function test_budget_view_tracks_real_spending_with_thresholds(): void
    {
        [$user, $household] = $this->foyer();

        $id = $this->createProject($user, $household->id, ['budget_total' => '1000'])->json('data.id');

        $account = Account::create([
            'household_id' => $household->id, 'name' => 'E2E TEST Compte Budget',
            'type' => 'courant', 'currency' => 'EUR', 'initial_balance' => 5000,
        ]);
        $account2 = Account::create([
            'household_id' => $household->id, 'name' => 'E2E TEST Compte Budget 2',
            'type' => 'epargne', 'currency' => 'EUR', 'initial_balance' => 5000,
        ]);

        $spend = function (string $amount) use ($user, $household, $account, $id): void {
            $this->actingAs($user)->withHeader('X-Household-Id', $household->id)->postJson('/api/transactions', [
                'type' => 'depense', 'amount' => $amount, 'account_id' => $account->id,
                'entry_date' => '2027-01-02', 'project_id' => $id,
            ])->assertStatus(201);
        };

        $budget = fn (): array => $this->actingAs($user)->withHeader('X-Household-Id', $household->id)
            ->getJson("/api/projects/{$id}")->json('budget');

        // 40 % → aucune alerte (sous le seuil de 50)
        $spend('400');
        $b = $budget();
        $this->assertSame('400.0000', $b['spent']);
        $this->assertSame('40.00', $b['percent']);
        $this->assertNull($b['alert']);

        // 60 % → seuil_50
        $spend('200');
        $b = $budget();
        $this->assertSame('600.0000', $b['spent']);
        $this->assertSame('400.0000', $b['remaining']);
        $this->assertSame('seuil_50', $b['alert']);

        // 80 % → seuil_75
        $spend('200');
        $this->assertSame('seuil_75', $budget()['alert']);

        // 95 % → seuil_90
        $spend('140');
        $this->assertSame('seuil_90', $budget()['alert']);

        // Dépassement : 1140 > 1000 → depassé, remaining négatif exact
        $spend('200');
        $b = $budget();
        $this->assertSame('depassé', $b['alert']);
        $this->assertSame('-140.0000', $b['remaining']);

        // Virement interne rattaché au projet : JAMAIS compté comme dépense (règle 6)
        $this->actingAs($user)->withHeader('X-Household-Id', $household->id)->postJson('/api/transactions', [
            'type' => 'virement', 'amount' => '900', 'account_id' => $account->id, 'account_id_to' => $account2->id,
            'entry_date' => '2027-01-03', 'project_id' => $id,
        ])->assertStatus(201);
        $this->assertSame('1140.0000', $budget()['spent']);

        // Projet SANS prévision : honnêteté — pas de pourcentage inventé
        $idNoBudget = $this->createProject($user, $household->id, ['name' => 'E2E TEST Sans budget'])->json('data.id');
        $bNo = $this->actingAs($user)->withHeader('X-Household-Id', $household->id)->getJson("/api/projects/{$idNoBudget}")->json('budget');
        $this->assertNull($bNo['planned']);
        $this->assertNull($bNo['percent']);
        $this->assertNull($bNo['alert']);
    }

    /** [E2E TEST] Suppression projet : les transactions rattachées SURVIVENT (lien relâché, jamais de perte comptable). */
    public function test_deleting_project_keeps_transactions(): void
    {
        [$user, $household] = $this->foyer();
        $id = $this->createProject($user, $household->id)->json('data.id');

        $account = Account::create([
            'household_id' => $household->id, 'name' => 'E2E TEST Compte Suppression',
            'type' => 'courant', 'currency' => 'EUR', 'initial_balance' => 1000,
        ]);
        $this->actingAs($user)->withHeader('X-Household-Id', $household->id)->postJson('/api/transactions', [
            'type' => 'depense', 'amount' => '75.25', 'account_id' => $account->id,
            'entry_date' => '2027-01-02', 'description' => 'E2E TEST Achat projet', 'project_id' => $id,
        ])->assertStatus(201);

        $this->actingAs($user)->withHeader('X-Household-Id', $household->id)->deleteJson("/api/projects/{$id}")->assertStatus(200);

        // La transaction existe toujours, project_id relâché (null) — comptabilité intacte
        $tx = Transaction::query()->where('description', 'E2E TEST Achat projet')->firstOrFail();
        $this->assertNull($tx->project_id);
        $this->assertTrue(bccomp((string) $tx->amount, '75.25', 4) === 0, 'montant conservé à décimale exacte');
    }

    /** [E2E TEST] Tâches : sous-tâches, jalons, responsable doit être membre du foyer, commentaire tracé avec auteur. */
    public function test_task_hierarchy_assignee_and_comments(): void
    {
        [$user, $household] = $this->foyer();
        [$user2] = $this->secondMember($household);

        $outsider = User::factory()->create(['email' => 'e2e-projets-ext@nexus.local', 'name' => 'E2E TEST extérieur']);
        $householdExt = Household::create(['name' => 'E2E TEST Foyer Extérieur']);
        HouseholdMember::create(['household_id' => $householdExt->id, 'user_id' => $outsider->id, 'role' => 'owner']);

        $id = $this->createProject($user, $household->id)->json('data.id');

        // Tâche racine + jalon
        $root = $this->actingAs($user)->withHeader('X-Household-Id', $household->id)
            ->postJson("/api/projects/{$id}/tasks", [
                'title' => 'E2E TEST Phase gros oeuvre', 'assignee_user_id' => $user2->id,
            ])->assertStatus(201)->json('data');
        $this->assertNull($root['parent_task_id']);

        $milestone = $this->actingAs($user)->withHeader('X-Household-Id', $household->id)
            ->postJson("/api/projects/{$id}/tasks", [
                'title' => 'E2E TEST Jalon réception', 'is_milestone' => true, 'due_date' => '2027-03-15',
            ])->assertStatus(201)->json('data');
        $this->assertTrue($milestone['is_milestone']);

        // Sous-tâche rattachée à la racine
        $sub = $this->actingAs($user)->withHeader('X-Household-Id', $household->id)
            ->postJson("/api/projects/{$id}/tasks", [
                'title' => 'E2E TEST Sous-tâche étanchéité', 'parent_task_id' => $root['id'],
            ])->assertStatus(201)->json('data');
        $this->assertSame($root['id'], $sub['parent_task_id']);

        // Responsable non-membre refusé (422)
        $bad = $this->actingAs($user)->withHeader('X-Household-Id', $household->id)
            ->postJson("/api/projects/{$id}/tasks", ['title' => 'E2E TEST Bad assignee', 'assignee_user_id' => $outsider->id]);
        $bad->assertStatus(422);
        $this->assertStringContainsString('membre du foyer', $bad->json('message'));

        // Parent d'un autre projet / inter-foyer refusé
        $otherProject = $this->createProject($user, $household->id, ['name' => 'E2E TEST Autre projet'])->json('data.id');
        $otherTask = $this->actingAs($user)->withHeader('X-Household-Id', $household->id)
            ->postJson("/api/projects/{$otherProject}/tasks", ['title' => 'E2E TEST Tâche autre projet'])->json('data.id');
        $crossParent = $this->actingAs($user)->withHeader('X-Household-Id', $household->id)
            ->postJson("/api/projects/{$id}/tasks", ['title' => 'E2E TEST Cross-parent', 'parent_task_id' => $otherTask]);
        $crossParent->assertStatus(422);

        // Cycle : une tâche ne peut pas être sa propre parente (via modification)
        $cycle = $this->actingAs($user)->withHeader('X-Household-Id', $household->id)
            ->patchJson("/api/projects/{$id}/tasks/{$root['id']}", ['parent_task_id' => $root['id']]);
        $cycle->assertStatus(422);

        // Commentaire tracé : auteur = utilisateur authentifié, jamais supposable
        $comment = $this->actingAs($user2)->withHeader('X-Household-Id', $household->id)
            ->postJson("/api/projects/{$id}/tasks/{$root['id']}/comments", [
                'body' => 'E2E TEST Avancement : échafaudages montés',
                'author' => 'Quelqu uninconnu', // tentation de spoof — ignoré par le serveur
            ])->assertStatus(201)->json('data');
        $this->assertSame('E2E TEST membre 2', $comment['author']);
        $this->assertNotNull($comment['created_at']);

        $show = $this->actingAs($user)->withHeader('X-Household-Id', $household->id)->getJson("/api/projects/{$id}");
        $rootShown = collect($show->json('tasks'))->firstWhere('id', $root['id']);
        $this->assertCount(1, $rootShown['comments']);
        $this->assertSame('E2E TEST membre 2', $rootShown['comments'][0]['author']);
        $this->assertSame('E2E TEST membre 2', $rootShown['assignee']); // nom du responsable résolu
    }

    /** [E2E TEST] Vue générale : compteurs par statut/kind, budget agrégé des projets actifs uniquement. */
    public function test_overview_counters_are_exact(): void
    {
        [$user, $household] = $this->foyer();

        $this->createProject($user, $household->id, ['name' => 'E2E TEST P1', 'budget_total' => '1000.50'])->assertStatus(201);
        $this->createProject($user, $household->id, ['name' => 'E2E TEST P2', 'kind' => 'voyage', 'budget_total' => '2500'])->assertStatus(201);
        $p3 = $this->createProject($user, $household->id, ['name' => 'E2E TEST P3 archived', 'kind' => 'epargne', 'budget_total' => '9999'])->json('data.id');
        $this->actingAs($user)->withHeader('X-Household-Id', $household->id)->patchJson("/api/projects/{$p3}", ['status' => 'archive']);

        $overview = $this->actingAs($user)->withHeader('X-Household-Id', $household->id)->getJson('/api/projects/overview');
        $overview->assertStatus(200);

        $this->assertSame(3, $overview->json('data.projects_count'));
        $this->assertSame(2, $overview->json('data.active_count')); // archive exclu
        $this->assertSame(2, $overview->json('data.by_status.planifie')); // P1 + P2
        $this->assertSame(1, $overview->json('data.by_status.archive'));
        $this->assertSame(1, $overview->json('data.by_kind.voyage'));
        $this->assertSame(1, $overview->json('data.by_kind.epargne'));
        // Budget agrégé : projets actifs uniquement (archive exclu), décimal exact
        $this->assertSame('3500.5000', $overview->json('data.total_budget'));
    }

    /** [E2E TEST] Filtres index : recherche ilike sur nom/description/catégorie + filtre kind. */
    public function test_index_filters_search_and_kind(): void
    {
        [$user, $household] = $this->foyer();

        $this->createProject($user, $household->id, ['name' => 'E2E TEST Rénovation toiture'])->assertStatus(201);
        $this->createProject($user, $household->id, ['name' => 'E2E TEST Vacation', 'kind' => 'voyage'])->assertStatus(201);

        $search = $this->actingAs($user)->withHeader('X-Household-Id', $household->id)->getJson('/api/projects?q=toiture');
        $this->assertCount(1, $search->json('data'));
        $this->assertStringContainsString('Rénovation', $search->json('data.0.name'));

        $byKind = $this->actingAs($user)->withHeader('X-Household-Id', $household->id)->getJson('/api/projects?kind=voyage');
        $this->assertCount(1, $byKind->json('data'));
        $this->assertSame('voyage', $byKind->json('data.0.kind'));

        $none = $this->actingAs($user)->withHeader('X-Household-Id', $household->id)->getJson('/api/projects?q=zzz-introuvable');
        $this->assertCount(0, $none->json('data'));
    }
}
