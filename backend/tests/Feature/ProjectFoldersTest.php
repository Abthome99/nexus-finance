<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Projects\Models\Project;
use App\Modules\Workspaces\Models\Household;
use App\Modules\Workspaces\Models\HouseholdMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * [E2E TEST] §4A volet 8 : dossiers de documents — création (owner/admin), doublon refusé,
 * classement à l'upload, isolation foyer (404/422), suppression qui « clase » les documents
 * au lieu de les supprimer (folder_id NULL, fichiers conservés). Données préfixées TEST.
 */
class ProjectFoldersTest extends TestCase
{
    use RefreshDatabase;

    private function foyer(): array
    {
        $user = User::factory()->create(['email' => 'e2e-dossiers@nexus.local', 'name' => 'E2E TEST Dossiers']);
        $household = Household::create(['name' => 'E2E TEST Foyer Dossiers']);
        HouseholdMember::create(['household_id' => $household->id, 'user_id' => $user->id, 'role' => 'owner']);

        return [$user, $household];
    }

    private function projet(Household $household): Project
    {
        return Project::create(['household_id' => $household->id, 'name' => 'E2E TEST Projet Dossiers', 'status' => 'en_cours', 'kind' => 'immobilier']);
    }

    private function auth(User $user, Household $household): self
    {
        $t = $this;
        $t->actingAs($user)->withHeader('X-Household-Id', $household->id);

        return $t;
    }

    public function test_folder_lifecycle_upload_and_unfile_on_delete(): void
    {
        Storage::fake('local');
        [$user, $household] = $this->foyer();
        $projet = $this->projet($household);

        $folder = $this->auth($user, $household)->postJson("/api/projects/{$projet->id}/folders", ['name' => 'E2E TEST Dossiers Devis'])->assertStatus(201);
        $folderId = $folder->json('data.id');

        // Doublon insensible à la casse au sein du projet → 422.
        $this->auth($user, $household)->postJson("/api/projects/{$projet->id}/folders", ['name' => 'e2e test DOSSIERS devis'])->assertStatus(422);

        // Upload classé + upload non classé.
        $up1 = $this->auth($user, $household)->post('/api/projects/' . $projet->id . '/documents', [
            'file' => UploadedFile::fake()->createWithContent('devis.txt', "E2E TEST devis\n"),
            'kind' => 'devis',
            'folder_id' => $folderId,
        ])->assertStatus(201);
        $this->assertSame($folderId, $up1->json('data.folder_id'));

        $up2 = $this->auth($user, $household)->post('/api/projects/' . $projet->id . '/documents', [
            'file' => UploadedFile::fake()->createWithContent('facture.txt', "E2E TEST facture\n"),
            'kind' => 'facture',
        ])->assertStatus(201);
        $this->assertNull($up2->json('data.folder_id'));

        // Liste des dossiers : compteur de documents exact.
        $liste = $this->auth($user, $household)->getJson("/api/projects/{$projet->id}/folders")->assertStatus(200);
        $this->assertCount(1, $liste->json('data'));
        $this->assertSame(1, $liste->json('data.0.document_count'));

        // Suppression du dossier : les documents SURVIVENT, folder_id devient NULL (non classés).
        $this->auth($user, $household)->deleteJson("/api/projects/{$projet->id}/folders/{$folderId}")->assertStatus(200);
        $apres = $this->auth($user, $household)->getJson("/api/projects/{$projet->id}/documents")->assertStatus(200);
        $this->assertCount(2, $apres->json('data'));
        $this->assertNull($apres->json('data.0.folder_id'));
        $this->assertNull($apres->json('data.1.folder_id'));
    }

    public function test_folder_isolation_and_member_rights(): void
    {
        Storage::fake('local');
        [$owner, $household] = $this->foyer();
        $membre = User::factory()->create(['email' => 'e2e-membre-dossiers@nexus.local', 'name' => 'E2E TEST Membre Dossiers']);
        HouseholdMember::create(['household_id' => $household->id, 'user_id' => $membre->id, 'role' => 'member']);
        $projet = $this->projet($household);

        // Gestion des dossiers réservée owner/admin → member refusé.
        $this->auth($membre, $household)->postJson("/api/projects/{$projet->id}/folders", ['name' => 'E2E TEST X'])->assertStatus(403);

        $folder = $this->auth($owner, $household)->postJson("/api/projects/{$projet->id}/folders", ['name' => 'E2E TEST Dossiers Admin'])->assertStatus(201);

        // Foyer tiers : la liste des dossiers du projet est inaccessible (404).
        $autre = Household::create(['name' => 'E2E TEST Foyer Tiers Dossiers']);
        HouseholdMember::create(['household_id' => $autre->id, 'user_id' => $owner->id, 'role' => 'owner']);
        $this->auth($owner, $autre)->getJson("/api/projects/{$projet->id}/folders")->assertNotFound();

        // Dossier existant mais d'un AUTRE foyer → classement refusé (422), jamais de liaison inter-foyer.
        $projetTiers = Project::create(['household_id' => $autre->id, 'name' => 'E2E TEST Projet Tiers Dossiers', 'status' => 'en_cours', 'kind' => 'personnel']);
        $fTiers = $this->auth($owner, $autre)->postJson("/api/projects/{$projetTiers->id}/folders", ['name' => 'E2E TEST Dossiers Tiers'])->assertStatus(201);
        $this->auth($owner, $household)->post('/api/projects/' . $projet->id . '/documents', [
            'file' => UploadedFile::fake()->createWithContent('z.txt', "E2E TEST\n"),
            'folder_id' => $fTiers->json('data.id'),
        ])->assertStatus(422);

        // Dossier inexistant → 422 également (refus explicite, pas de classement silencieux).
        $this->auth($owner, $household)->post('/api/projects/' . $projet->id . '/documents', [
            'file' => UploadedFile::fake()->createWithContent('y.txt', "E2E TEST\n"),
            'folder_id' => '00000000-0000-0000-0000-000000000000',
        ])->assertStatus(422);
    }
}