<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Projects\Models\Project;
use App\Modules\Transactions\Models\Transaction;
use App\Modules\Workspaces\Models\Household;
use App\Modules\Workspaces\Models\HouseholdMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * [E2E TEST] §4A volets 4/6/8/9/10/11 — ressources projet : budget par catégorie +
 * financements + imprévus, documents (stockage local), planning, prévisions honnêtes,
 * assistant IA contextuel (Ollama simulé), journal d'activité, droits owner/admin vs member.
 * Données de test uniquement ; isolation foyer vérifiée systématiquement (règle 3).
 */
class ProjectResourcesTest extends TestCase
{
    use RefreshDatabase;

    private function foyer(): array
    {
        $user = User::factory()->create(['email' => 'e2e-ressources@nexus.local', 'name' => 'E2E TEST Resources']);
        $household = Household::create(['name' => 'E2E TEST Foyer Ressources']);
        HouseholdMember::create(['household_id' => $household->id, 'user_id' => $user->id, 'role' => 'owner']);
        $account = Account::create([
            'household_id' => $household->id, 'name' => 'E2E TEST Compte Ressources',
            'type' => 'courant', 'currency' => 'EUR', 'initial_balance' => 0,
        ]);

        return [$user, $household, $account];
    }

    private function projet(Household $household, array $extra = []): Project
    {
        return Project::create(array_merge([
            'household_id' => $household->id,
            'name'         => 'E2E TEST Projet Ressources',
            'status'       => 'en_cours',
            'kind'         => 'immobilier',
        ], $extra));
    }

    private function depense(Household $household, Project $projet, Account $compte, string $category, string $amount, string $date): Transaction
    {
        return Transaction::create([
            'household_id' => $household->id,
            'account_id'   => $compte->id,
            'project_id'   => $projet->id,
            'type'         => 'depense',
            'amount'       => $amount,
            'entry_date'   => $date,
            'description'  => 'E2E TEST dépense',
            'category'     => $category,
        ]);
    }

    private function auth(User $user, Household $household): self
    {
        $t = $this;
        $t->actingAs($user)->withHeader('X-Household-Id', $household->id);

        return $t;
    }

    /** [E2E TEST] volet 4 : lignes par catégorie vs réel + financements + imprévus (bcmath exact). */
    public function test_budget_lines_financings_and_unexpected(): void
    {
        [$user, $household, $account] = $this->foyer();
        $projet = $this->projet($household, ['budget_total' => '5000']);
        $today = now()->toDateString();

        $this->depense($household, $projet, $account, 'Carrelage', '400.00', $today);
        $this->depense($household, $projet, $account, 'carrelage ', '150.50', $today); // casse/espaces : même catégorie
        $this->depense($household, $projet, $account, 'Électricité', '200.00', $today); // sans ligne de prévision → imprévu

        $lignes = $this->auth($user, $household)->postJson("/api/projects/{$projet->id}/budget-lines", ['category' => 'Carrelage', 'planned' => '1000'])->assertStatus(201);
        $this->assertSame('1000.0000', $lignes->json('data.planned'));

        // Doublon de catégorie (insensible à la casse) → refus.
        $this->auth($user, $household)->postJson("/api/projects/{$projet->id}/budget-lines", ['category' => 'CARRELAGE', 'planned' => '10'])->assertStatus(422);

        $fin = $this->auth($user, $household)->postJson("/api/projects/{$projet->id}/financings", [
            'kind' => 'apport', 'label' => 'E2E TEST apport personnel', 'amount' => '1500', 'funded_on' => $today,
        ])->assertStatus(201);
        $this->assertSame('1500.0000', $fin->json('data.amount'));

        $detail = $this->auth($user, $household)->getJson("/api/projects/{$projet->id}/budget")->assertStatus(200);
        $line = collect($detail->json('data.lines'))->firstWhere('category', 'Carrelage');
        $this->assertSame('550.5000', $line['spent']);      // 400 + 150.50 (catégories normalisées fusionnées)
        $this->assertSame('449.5000', $line['remaining']);
        $this->assertFalse($line['over']);
        $this->assertSame('200.0000', $detail->json('data.unexpected_total')); // Électricité hors prévision
        $this->assertSame('1500.0000', $detail->json('data.financed_total'));
        $this->assertSame('3500.0000', $detail->json('data.funding_gap'));     // 5000 - 1500

        // Sans aucune ligne de prévision : imprévus non calculables honnêtement → null.
        $autre = $this->projet($household, ['name' => 'E2E TEST Projet Sans Lignes']);
        $detail2 = $this->auth($user, $household)->getJson("/api/projects/{$autre->id}/budget")->assertStatus(200);
        $this->assertNull($detail2->json('data.unexpected_total'));
        $this->assertNull($detail2->json('data.funding_gap')); // budget non saisi
    }

    /** [E2E TEST] volet 11 (droits) : member contributor → 403 sur l'encadrement ; owner autorisé. */
    public function test_member_cannot_manage_but_owner_can(): void
    {
        [$owner, $household] = $this->foyer();
        $membre = User::factory()->create(['email' => 'e2e-membre-ressources@nexus.local', 'name' => 'E2E TEST Membre']);
        HouseholdMember::create(['household_id' => $household->id, 'user_id' => $membre->id, 'role' => 'member']);
        $projet = $this->projet($household);

        $this->auth($membre, $household)->postJson("/api/projects/{$projet->id}/budget-lines", ['category' => 'X', 'planned' => '10'])->assertStatus(403);
        $this->auth($owner, $household)->postJson("/api/projects/{$projet->id}/budget-lines", ['category' => 'X', 'planned' => '10'])->assertStatus(201);
    }

    /** [E2E TEST] volet 8 : documents — upload local, liste, téléchargement, suppression ; isolation foyer. */
    public function test_documents_upload_download_delete_and_isolation(): void
    {
        Storage::fake('local');
        [$user, $household, $account] = $this->foyer();
        $projet = $this->projet($household);

        $upload = $this->auth($user, $household)
            ->post('/api/projects/' . $projet->id . '/documents', [
                'file' => UploadedFile::fake()->createWithContent('devis.txt', "Devis E2E TEST\n"),
                'kind' => 'devis',
                'note' => 'E2E TEST devis fournisseur',
            ]);
        $upload->assertStatus(201);
        $docId = $upload->json('data.id');
        $this->assertSame('devis', $upload->json('data.kind'));

        $liste = $this->auth($user, $household)->getJson("/api/projects/{$projet->id}/documents")->assertStatus(200);
        $this->assertCount(1, $liste->json('data'));

        $download = $this->auth($user, $household)->get("/api/projects/{$projet->id}/documents/{$docId}")->assertOk();
        // Réponse binaire en streaming : le contenu se lit via streamedContent(), pas getContent().
        $this->assertSame("Devis E2E TEST\n", $download->streamedContent());
        // Isolation : un foyer tiers ne voit ni ne télécharge le document (404).
        $autre = Household::create(['name' => 'E2E TEST Foyer Tiers Ressources']);
        HouseholdMember::create(['household_id' => $autre->id, 'user_id' => $user->id, 'role' => 'owner']);
        $this->auth($user, $autre)->getJson("/api/projects/{$projet->id}/documents")->assertNotFound();
        $this->auth($user, $autre)->get("/api/projects/{$projet->id}/documents/{$docId}")->assertNotFound();

        $this->auth($user, $household)->deleteJson("/api/projects/{$projet->id}/documents/{$docId}")->assertOk();
        $apres = $this->auth($user, $household)->getJson("/api/projects/{$projet->id}/documents")->assertOk();
        $this->assertEmpty($apres->json('data'));
    }

    /** [E2E TEST] volet 6 : planning chronologique + retards + rappels 7 jours + plage. */
    public function test_planning_chronology_overdue_and_reminders(): void
    {
        [$user, $household] = $this->foyer();
        $projet = $this->projet($household);

        $taches = [
            ['title' => 'E2E TEST En retard', 'status' => 'en_cours', 'start_date' => now()->subDays(10)->toDateString(), 'due_date' => now()->subDay()->toDateString()],
            ['title' => 'E2E TEST Cette semaine', 'status' => 'a_faire', 'start_date' => now()->toDateString(), 'due_date' => now()->addDays(3)->toDateString()],
            ['title' => 'E2E TEST Hors délai', 'status' => 'a_faire', 'start_date' => now()->toDateString(), 'due_date' => now()->addDays(30)->toDateString()],
            ['title' => 'E2E TEST Faite en retard', 'status' => 'fait', 'due_date' => now()->subDays(5)->toDateString()], // faite : jamais « en retard »
        ];
        foreach ($taches as $t) {
            $this->auth($user, $household)->postJson("/api/projects/{$projet->id}/tasks", $t)->assertStatus(201);
        }

        $planning = $this->auth($user, $household)->getJson("/api/projects/{$projet->id}/planning")->assertStatus(200);
        $this->assertSame(1, $planning->json('data.overdue_count')); // seule la non-faire à échéance passée
        $cetteSemaine = collect($planning->json('data.upcoming_7d'))->firstWhere('title', 'E2E TEST Cette semaine');
        $this->assertNotNull($cetteSemaine, 'Échéance à +3j doit figurer aux rappels 7 jours');
        // La tâche en retard (échéance passée) N'est PAS « à venir » ; « hors délai » (+30j) non plus → 1 seule échéance sous 7 jours.
        $this->assertCount(1, $planning->json('data.upcoming_7d'));
        $titles = array_column($planning->json('data.tasks'), 'title');
        $this->assertSame('E2E TEST En retard', $titles[0]); // tri chronologique par début
        $this->assertNotNull($planning->json('data.range.start'));
        $this->assertNotNull($planning->json('data.range.end'));
    }

    /** [E2E TEST] volet 9 : prévisions honnêtes — cadence, coût projeté, scénarios = hypothèses ; données manquantes → indisponible. */
    public function test_forecast_honest_computation_and_insufficient_data(): void
    {
        [$user, $household, $account] = $this->foyer();
        $projet = $this->projet($household, ['start_date' => now()->toDateString(), 'end_date' => now()->addDay()->toDateString()]);

        // Aucune dépense : prévision refusée honnêtement (aucun chiffre inventé).
        $vide = $this->auth($user, $household)->getJson("/api/projects/{$projet->id}/forecast")->assertStatus(200);
        $this->assertFalse($vide->json('data.available'));
        $this->assertNotNull($vide->json('data.reason'));
        $this->assertNull($vide->json('data.projected_final_cost'));

        // Une dépense d'aujourd'hui, fin estimée demain (end_date = +1j) : 1 jour restant,
        // coût projeté = dépensé + cadence × 1 jour. Scénarios = hypothèses (facteurs sur la cadence).
        $this->depense($household, $projet, $account, 'Matériaux', '300.00', now()->toDateString());
        $f = $this->auth($user, $household)->getJson("/api/projects/{$projet->id}/forecast")->assertStatus(200);
        $this->assertTrue($f->json('data.available'));
        $this->assertSame('300.0000', $f->json('data.spent'));
        $this->assertSame(1, $f->json('data.elapsed_days'));
        $this->assertSame(1, $f->json('data.days_remaining'));
        $this->assertSame('600.0000', $f->json('data.projected_final_cost'));  // 300 + 300×1
        $this->assertSame('600.0000', $f->json('data.scenarios.normal'));      // 300 + 300×1×1,00
        $this->assertSame('525.0000', $f->json('data.scenarios.optimiste'));   // 300 + 225×1
        $this->assertSame('675.0000', $f->json('data.scenarios.pessimiste'));  // 300 + 375×1
        $this->assertStringContainsString('hypothèses', $f->json('data.hypotheses'));

        // Fin plus lointaine (+5j) : projection = 300 + cadence(300/j) × 5 = 1800.
        $projet->update(['end_date' => now()->addDays(5)->toDateString()]);
        $f2 = $this->auth($user, $household)->getJson("/api/projects/{$projet->id}/forecast")->assertStatus(200);
        $this->assertSame('1800.0000', $f2->json('data.projected_final_cost')); // 300 + 300×5
        $this->assertSame('1425.0000', $f2->json('data.scenarios.optimiste'));  // 300 + 225×5
        $this->assertSame('1800.0000', $f2->json('data.scenarios.normal'));      // 300 + 300×5
        $this->assertSame('2175.0000', $f2->json('data.scenarios.pessimiste')); // 300 + 375×5
    }

    /** [E2E TEST] volet 10 : assistant IA projet — contexte Ollama simulé contient le projet ; titre de conversation tracé. */
    public function test_project_assistant_uses_local_ollama_and_persists(): void
    {
        [$user, $household, $account] = $this->foyer();
        $projet = $this->projet($household, ['budget_total' => '1000']);
        $this->depense($household, $projet, $account, 'Matériaux', '250.00', now()->toDateString());

        // Détection déterministe : 1ʳᵉ réponse OK puis moteur local indisponible (500).
        // (Deux appels Http::fake() successifs ne remplacent pas le motif précédent → compteur.)
        $appels = 0;
        Http::fake([
            '*/api/chat' => function () use (&$appels) {
                $appels++;

                return $appels === 1
                    ? Http::response(['message' => ['role' => 'assistant', 'content' => 'Le projet E2E TEST est sous contrôle.']], 200)
                    : Http::response('serveur absent', 500);
            },
        ]);

        $rep = $this->auth($user, $household)->postJson("/api/projects/{$projet->id}/assistant", ['question' => 'Où en est le projet ?'])->assertStatus(200);
        $this->assertSame('Le projet E2E TEST est sous contrôle.', $rep->json('data.message.content'));
        $this->assertStringStartsWith('Projet : ', $rep->json('data.conversation.title'));

        // Ollama indisponible → réponse d'erreur HONNÊTE (jamais d'hallucination).
        $err = $this->auth($user, $household)->postJson("/api/projects/{$projet->id}/assistant", ['question' => 'Bilan ?'])->assertStatus(200);
        $meta = $err->json('data.message.meta') ?? [];
        $this->assertSame(true, ($meta['error'] ?? null));
        $this->assertStringContainsString('Assistant indisponible', $err->json('data.message.content'));
    }

    /** [E2E TEST] volet 11 : journal d'activité traçable (auteur + verbes) sur les mutations projet/tâches. */
    public function test_activity_journal_is_traceable(): void
    {
        [$user, $household] = $this->foyer();

        $projet = $this->auth($user, $household)->postJson('/api/projects', ['name' => 'E2E TEST Projet Journal'])->assertStatus(201);
        $projetId = $projet->json('data.id');
        $this->auth($user, $household)->postJson("/api/projects/{$projetId}/tasks", ['title' => 'E2E TEST Tâche journal'])->assertStatus(201);

        $activities = $this->auth($user, $household)->getJson("/api/projects/{$projetId}/activities")->assertStatus(200);
        $actions = array_column($activities->json('data'), 'action');
        $this->assertContains('projet.cree', $actions);
        $this->assertContains('tache.creee', $actions);
        $this->assertSame('E2E TEST Resources', $activities->json('data.0.author')); // auteur tracé, jamais supposable
        $this->assertArrayHasKey('label', $activities->json('data.0'));               // libellé français fourni par l'API

        // Le journal SURVIT à la suppression du projet (traçabilité), project_id devient null.
        $this->auth($user, $household)->deleteJson("/api/projects/{$projetId}")->assertOk();
        $autres = \App\Modules\Projects\Models\ProjectActivity::where('household_id', $household->id)->count();
        $this->assertGreaterThan(0, $autres);
    }
}
