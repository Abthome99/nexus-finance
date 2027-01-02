<?php

namespace App\Modules\Projects\Http\Controllers;

use App\Models\User;
use App\Modules\Ai\Services\AssistantService;
use App\Modules\Projects\Models\Project;
use App\Modules\Projects\Models\ProjectActivity;
use App\Modules\Projects\Models\ProjectBudgetLine;
use App\Modules\Projects\Models\ProjectDocument;
use App\Modules\Projects\Models\ProjectDocumentFolder;
use App\Modules\Projects\Models\ProjectFinancing;
use App\Modules\Projects\Services\ProjectForecastService;
use App\Modules\Projects\Services\ProjectService;
use App\Modules\Workspaces\Models\HouseholdMember;
use App\Modules\Workspaces\Services\HouseholdResolver;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * §4A volets 4 (budget par catégorie/financements/imprévus), 6 (planning), 8 (documents),
 * 9 (prévisions), 10 (assistant projet), 11 (activité + droits) — endpoints REST rattachés
 * au projet, isolation foyer systématique (règle 3), montants décimaux (règle 2).
 * Droits v1 : contribution ouverte à tout membre (tâches/commentaires ailleurs),
 * ENCADREMENT réservée aux rôles owner/admin (suppression projet, lignes/financements/documents).
 */
class ProjectResourcesController
{
    public function __construct(
        private readonly HouseholdResolver $resolver,
        private readonly ProjectService $service,
        private readonly ProjectForecastService $forecast,
        private readonly AssistantService $assistant,
    ) {}

    // ---- Volet 4 : budget détaillé + financements + imprévus ----

    public function budgetDetail(Request $request, string $project): \Illuminate\Http\JsonResponse
    {
        [$household, $projectModel] = $this->resolveProject($request, $project);

        return response()->json(['data' => $this->service->budgetDetail($projectModel)]);
    }

    public function storeLine(Request $request, string $project): \Illuminate\Http\JsonResponse
    {
        [$household, $projectModel] = $this->resolveProject($request, $project);
        if ($denied = $this->requireManager($request, $household)) {
            return $denied;
        }

        $validated = $request->validate([
            'category' => ['required', 'string', 'max:100'],
            'planned'  => ['required', 'numeric', 'min:0', 'max:999999999999'], // decimal(18,4)
        ]);

        $category = trim($validated['category']);
        $exists = ProjectBudgetLine::where('project_id', $projectModel->id)
            ->whereRaw('LOWER(TRIM(category)) = ?', [mb_strtolower($category)])
            ->exists();
        if ($exists) {
            return response()->json(['message' => 'Une ligne de budget existe déjà pour cette catégorie.'], 422);
        }

        $line = ProjectBudgetLine::create([
            'household_id' => $household->id,
            'project_id'   => $projectModel->id,
            'category'     => $category,
            'planned'      => $validated['planned'],
        ]);

        ProjectActivity::log($household->id, $projectModel->id, $request->user()?->id, 'ligne_budget.creee', 'project_budget_line', $line->id, ['category' => $line->category]);

        return response()->json(['data' => $this->presentLine($line)], 201);
    }

    public function updateLine(Request $request, string $project, string $line): \Illuminate\Http\JsonResponse
    {
        [$household, $projectModel] = $this->resolveProject($request, $project);
        if ($denied = $this->requireManager($request, $household)) {
            return $denied;
        }

        $lineModel = ProjectBudgetLine::where('id', $line)
            ->where('household_id', $household->id)
            ->where('project_id', $projectModel->id)
            ->firstOrFail();

        $validated = $request->validate([
            'category' => ['sometimes', 'string', 'max:100'],
            'planned'  => ['sometimes', 'numeric', 'min:0', 'max:999999999999'],
        ]);

        if (isset($validated['category'])) {
            $category = trim($validated['category']);
            $duplicate = ProjectBudgetLine::where('project_id', $projectModel->id)
                ->where('id', '!=', $lineModel->id)
                ->whereRaw('LOWER(TRIM(category)) = ?', [mb_strtolower($category)])
                ->exists();
            if ($duplicate) {
                return response()->json(['message' => 'Une ligne de budget existe déjà pour cette catégorie.'], 422);
            }
            $lineModel->category = $category;
        }
        if (isset($validated['planned'])) {
            $lineModel->planned = $validated['planned'];
        }
        $lineModel->save();

        ProjectActivity::log($household->id, $projectModel->id, $request->user()?->id, 'ligne_budget.modifiee', 'project_budget_line', $lineModel->id);

        return response()->json(['data' => $this->presentLine($lineModel->fresh())]);
    }

    public function destroyLine(Request $request, string $project, string $line): \Illuminate\Http\JsonResponse
    {
        [$household, $projectModel] = $this->resolveProject($request, $project);
        if ($denied = $this->requireManager($request, $household)) {
            return $denied;
        }

        $lineModel = ProjectBudgetLine::where('id', $line)
            ->where('household_id', $household->id)
            ->where('project_id', $projectModel->id)
            ->firstOrFail();
        $lineModel->delete();

        ProjectActivity::log($household->id, $projectModel->id, $request->user()?->id, 'ligne_budget.supprimee', 'project_budget_line', $lineModel->id);

        return response()->json(['message' => 'Ligne de budget supprimée.']);
    }

    public function storeFinancing(Request $request, string $project): \Illuminate\Http\JsonResponse
    {
        [$household, $projectModel] = $this->resolveProject($request, $project);
        if ($denied = $this->requireManager($request, $household)) {
            return $denied;
        }

        $validated = $request->validate([
            'kind'      => ['nullable', 'in:' . implode(',', ProjectFinancing::KINDS)],
            'label'     => ['required', 'string', 'max:150'],
            'amount'    => ['required', 'numeric', 'min:0.01', 'max:999999999999'],
            'funded_on' => ['nullable', 'date'],
            'note'      => ['nullable', 'string', 'max:2000'],
        ]);

        $financing = ProjectFinancing::create([
            'household_id' => $household->id,
            'project_id'   => $projectModel->id,
            'kind'         => $validated['kind'] ?? 'apport',
            'label'        => $validated['label'],
            'amount'       => $validated['amount'],
            'funded_on'    => $validated['funded_on'] ?? null,
            'note'         => $validated['note'] ?? null,
        ]);

        ProjectActivity::log($household->id, $projectModel->id, $request->user()?->id, 'financement.ajoute', 'project_financing', $financing->id, ['label' => $financing->label]);

        return response()->json(['data' => $this->presentFinancing($financing)], 201);
    }

    public function destroyFinancing(Request $request, string $project, string $financing): \Illuminate\Http\JsonResponse
    {
        [$household, $projectModel] = $this->resolveProject($request, $project);
        if ($denied = $this->requireManager($request, $household)) {
            return $denied;
        }

        $financingModel = ProjectFinancing::where('id', $financing)
            ->where('household_id', $household->id)
            ->where('project_id', $projectModel->id)
            ->firstOrFail();
        $financingModel->delete();

        ProjectActivity::log($household->id, $projectModel->id, $request->user()?->id, 'financement.supprime', 'project_financing', $financingModel->id);

        return response()->json(['message' => 'Financement supprimé.']);
    }

    // ---- Volet 8 : documents (stockage LOCAL uniquement — règle 4) ----

    public function indexDocuments(Request $request, string $project): \Illuminate\Http\JsonResponse
    {
        [$household, $projectModel] = $this->resolveProject($request, $project);

        $documents = ProjectDocument::where('household_id', $household->id)
            ->where('project_id', $projectModel->id)
            ->when($request->filled('folder_id'), fn ($q) => $q->where('folder_id', $request->query('folder_id')))
            ->with('uploader:id,name')
            ->orderByDesc('created_at')
            ->get();

        return response()->json(['data' => $documents->map(fn (ProjectDocument $d) => $this->presentDocument($d))->all()]);
    }

    public function uploadDocument(Request $request, string $project): \Illuminate\Http\JsonResponse
    {
        [$household, $projectModel] = $this->resolveProject($request, $project);
        if ($denied = $this->requireManager($request, $household)) {
            return $denied;
        }

        $validated = $request->validate([
            'file' => ['required', 'file', 'mimes:pdf,png,jpg,jpeg,webp,csv,txt', 'max:10240'], // 10 Mo
            'kind' => ['nullable', 'in:' . implode(',', ProjectDocument::KINDS)],
            'note' => ['nullable', 'string', 'max:2000'],
            'folder_id' => ['nullable', 'uuid'], // dossier cible (§4A volet 8) — appartenance projet+foyer vérifiée ci-dessous
        ]);

        // Le dossier doit appartenir AU projet ET au foyer courant (règle 3) — sinon refus explicite.
        $folderId = $validated['folder_id'] ?? null;
        if ($folderId !== null) {
            $folderExists = ProjectDocumentFolder::query()
                ->where('id', $folderId)
                ->where('project_id', $projectModel->id)
                ->where('household_id', $household->id)
                ->exists();
            if (!$folderExists) {
                return response()->json(['message' => 'Dossier introuvable dans ce foyer/projet : classement impossible.'], 422);
            }
        }

        /** @var \Illuminate\Http\UploadedFile $file */
        $file = $request->file('file');
        $extension = strtolower(pathinfo($file->getClientOriginalName(), PATHINFO_EXTENSION)) ?: 'bin';
        $extension = preg_replace('/[^a-z0-9]/', '', $extension) ?: 'bin';
        $uuid = Str::uuid()->toString();

        $path = $file->storeAs('projects-documents/' . $household->id, $uuid . '.' . $extension, 'local');
        if ($path === false) {
            return response()->json(['message' => 'Stockage local indisponible — document non enregistré.'], 500);
        }

        $document = ProjectDocument::create([
            'household_id'   => $household->id,
            'project_id'     => $projectModel->id,
            'uploaded_by'    => $request->user()?->id,
            'kind'           => $validated['kind'] ?? 'autre',
            'file_path'      => $path,
            'original_name'  => mb_substr($file->getClientOriginalName(), 0, 255),
            'mime'           => $file->getMimeType(),
            'size'           => $file->getSize(),
            'note'           => $validated['note'] ?? null,
            'folder_id'      => $folderId,
        ]);

        ProjectActivity::log($household->id, $projectModel->id, $request->user()?->id, 'document.uploade', 'project_document', $document->id, ['original_name' => $document->original_name]);

        return response()->json(['data' => $this->presentDocument($document)], 201);
    }

    public function downloadDocument(Request $request, string $project, string $document)
    {
        [$household, $projectModel] = $this->resolveProject($request, $project);

        $documentModel = ProjectDocument::where('id', $document)
            ->where('household_id', $household->id)
            ->where('project_id', $projectModel->id)
            ->firstOrFail();

        if (!Storage::disk('local')->exists($documentModel->file_path)) {
            return response()->json(['message' => 'Fichier introuvable sur le stockage local.'], 404);
        }

        return response()->download(
            Storage::disk('local')->path($documentModel->file_path),
            $documentModel->original_name,
            ['Content-Type' => $documentModel->mime ?? 'application/octet-stream']
        );
    }

    public function destroyDocument(Request $request, string $project, string $document): \Illuminate\Http\JsonResponse
    {
        [$household, $projectModel] = $this->resolveProject($request, $project);
        if ($denied = $this->requireManager($request, $household)) {
            return $denied;
        }

        $documentModel = ProjectDocument::where('id', $document)
            ->where('household_id', $household->id)
            ->where('project_id', $projectModel->id)
            ->firstOrFail();

        if (Storage::disk('local')->exists($documentModel->file_path)) {
            Storage::disk('local')->delete($documentModel->file_path);
        }
        $documentModel->delete();

        ProjectActivity::log($household->id, $projectModel->id, $request->user()?->id, 'document.supprime', 'project_document', $documentModel->id);

        return response()->json(['message' => 'Document supprimé.']);
    }

    // ---- Volet 11 : journal d'activité ----

    // ——— Dossiers de documents (§4A volet 8) : plans par projet, gestion réservée owner/admin ———

    public function indexFolders(Request $request, string $project): \Illuminate\Http\JsonResponse
    {
        [$household, $projectModel] = $this->resolveProject($request, $project);

        $folders = ProjectDocumentFolder::where('household_id', $household->id)
            ->where('project_id', $projectModel->id)
            ->orderBy('name')
            ->get();

        return response()->json(['data' => $folders->map(fn (ProjectDocumentFolder $f) => [
            'id'             => $f->id,
            'name'           => $f->name,
            'created_at'     => $f->created_at?->toIso8601String(),
            'document_count' => ProjectDocument::where('household_id', $household->id)
                ->where('project_id', $projectModel->id)
                ->where('folder_id', $f->id)
                ->count(),
        ])->all()]);
    }

    public function storeFolder(Request $request, string $project): \Illuminate\Http\JsonResponse
    {
        [$household, $projectModel] = $this->resolveProject($request, $project);
        if ($denied = $this->requireManager($request, $household)) {
            return $denied;
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
        ]);

        $name = trim($validated['name']);
        if ($name === '') {
            return response()->json(['message' => 'Le nom du dossier ne peut pas être vide.'], 422);
        }

        // Doublon insensible à la casse au sein du projet (comparaison normalisée).
        $duplicate = ProjectDocumentFolder::where('household_id', $household->id)
            ->where('project_id', $projectModel->id)
            ->get()
            ->first(fn (ProjectDocumentFolder $f) => mb_strtolower($f->name) === mb_strtolower($name));
        if ($duplicate !== null) {
            return response()->json(['message' => 'Un dossier porte déjà ce nom dans ce projet.'], 422);
        }

        $folder = ProjectDocumentFolder::create([
            'household_id' => $household->id,
            'project_id'   => $projectModel->id,
            'name'         => $name,
            'created_by'   => $request->user()?->id,
        ]);

        ProjectActivity::log($household->id, $projectModel->id, $request->user()?->id, 'dossier.cree', 'project_document_folder', $folder->id, ['name' => $folder->name]);

        return response()->json(['data' => [
            'id'         => $folder->id,
            'name'       => $folder->name,
            'created_at' => $folder->created_at?->toIso8601String(),
        ]], 201);
    }

    public function destroyFolder(Request $request, string $project, string $folder): \Illuminate\Http\JsonResponse
    {
        [$household, $projectModel] = $this->resolveProject($request, $project);
        if ($denied = $this->requireManager($request, $household)) {
            return $denied;
        }

        $folderModel = ProjectDocumentFolder::where('id', $folder)
            ->where('household_id', $household->id)
            ->where('project_id', $projectModel->id)
            ->firstOrFail();

        // La FK nullOnDelete laisse les documents « non classés » — jamais de destruction silencieuse.
        $folderModel->delete();

        ProjectActivity::log($household->id, $projectModel->id, $request->user()?->id, 'dossier.supprime', 'project_document_folder', $folderModel->id, ['name' => $folderModel->name]);

        return response()->json(['data' => ['id' => $folderModel->id]], 200);
    }

    public function indexActivities(Request $request, string $project): \Illuminate\Http\JsonResponse
    {
        [$household, $projectModel] = $this->resolveProject($request, $project);

        $activities = ProjectActivity::where('household_id', $household->id)
            ->where('project_id', $projectModel->id)
            ->with('author:id,name')
            ->orderByDesc('created_at')
            ->limit(100)
            ->get();

        return response()->json(['data' => $activities->map(fn (ProjectActivity $a) => [
            'id'         => $a->id,
            'action'     => $a->action,
            'label'      => ProjectActivity::ACTIONS[$a->action] ?? $a->action,
            'author'     => $a->author?->name,
            'entity_id'  => $a->entity_id,
            'payload'    => $a->payload,
            'created_at' => $a->created_at?->toIso8601String(),
        ])->all()]);
    }

    // ---- Volet 9 : prévisions (calculs honnêtes, scénarios = hypothèses) ----

    public function forecast(Request $request, string $project): \Illuminate\Http\JsonResponse
    {
        [$household, $projectModel] = $this->resolveProject($request, $project);

        return response()->json(['data' => $this->forecast->build($projectModel)]);
    }

    // ---- Volet 6 : planning (chronologique, retards, rappels 7 jours) ----

    public function planning(Request $request, string $project): \Illuminate\Http\JsonResponse
    {
        [$household, $projectModel] = $this->resolveProject($request, $project);

        return response()->json(['data' => $this->service->planning($projectModel)]);
    }

    // ---- Volet 10 : assistant IA local contextuel projet (Ollama exclusivement) ----

    public function askAssistant(Request $request, string $project): \Illuminate\Http\JsonResponse
    {
        [$household, $projectModel] = $this->resolveProject($request, $project);

        $validated = $request->validate([
            'question'        => ['required', 'string', 'max:2000'],
            'conversation_id' => ['nullable', 'uuid'],
        ]);

        $conversation = null;
        if (!empty($validated['conversation_id'])) {
            $conversation = \App\Modules\Ai\Models\AiConversation::where('id', $validated['conversation_id'])
                ->where('household_id', $household->id)
                ->firstOrFail();
        }

        $message = $this->assistant->ask($household, $validated['question'], $conversation, $projectModel);

        return response()->json(['data' => [
            'message'      => [
                'id'         => $message->id,
                'role'       => $message->role,
                'content'    => $message->content,
                'meta'       => $message->meta,
                'created_at' => $message->created_at?->toIso8601String(),
            ],
            'conversation' => [
                'id'    => $message->ai_conversation_id,
                'title' => \App\Modules\Ai\Models\AiConversation::find($message->ai_conversation_id)?->title,
            ],
        ]]);
    }

    // ---- Helpers ----

    /** @return array{0:\App\Modules\Workspaces\Models\Household, 1:Project} */
    private function resolveProject(Request $request, string $projectId): array
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $projectModel = Project::where('id', $projectId)
            ->where('household_id', $household->id)
            ->firstOrFail();

        return [$household, $projectModel];
    }

    /** Encadrement réservé owner/admin ; null si l'action est autorisée. */
    private function requireManager(Request $request, $household): ?\Illuminate\Http\JsonResponse
    {
        $role = HouseholdMember::where('household_id', $household->id)
            ->where('user_id', $request->user()?->id)
            ->value('role');

        if (!in_array($role, [HouseholdMember::ROLE_OWNER, HouseholdMember::ROLE_ADMIN], true)) {
            return response()->json(['message' => 'Droits insuffisants : action réservée aux rôles owner/admin du foyer.'], 403);
        }

        return null;
    }

    private function presentLine(ProjectBudgetLine $line): array
    {
        return [
            'id'        => $line->id,
            'category'  => $line->category,
            'planned'   => number_format((float) $line->planned, 4, '.', ''),
        ];
    }

    private function presentFinancing(ProjectFinancing $financing): array
    {
        return [
            'id'        => $financing->id,
            'kind'      => $financing->kind,
            'label'     => $financing->label,
            'amount'    => number_format((float) $financing->amount, 4, '.', ''),
            'funded_on' => $financing->funded_on?->format('Y-m-d'),
            'note'      => $financing->note,
        ];
    }

    private function presentDocument(ProjectDocument $document): array
    {
        return [
            'id'            => $document->id,
            'kind'          => $document->kind,
            'original_name' => $document->original_name,
            'mime'          => $document->mime,
            'size'          => $document->size,
            'note'          => $document->note,
            'folder_id'     => $document->folder_id,
            'uploaded_by'   => $document->uploader?->name,
            'created_at'    => $document->created_at?->toIso8601String(),
        ];
    }
}
