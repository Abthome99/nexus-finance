<?php

namespace App\Modules\Imports\Http\Controllers;

use App\Models\User;
use App\Modules\Imports\Models\ImportJob;
use App\Modules\Imports\Services\CsvImportService;
use App\Modules\Imports\Services\PdfStatementParser;
use App\Modules\Workspaces\Services\HouseholdResolver;
use Illuminate\Http\Request;
use InvalidArgumentException;

class ImportController
{
    public function __construct(
        private readonly HouseholdResolver $resolver,
        private readonly CsvImportService $service,
    ) {}

    /** Upload d'un relevé CSV → parsing local + file de validation (jamais d'insertion silencieuse). */
    public function store(Request $request): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:10240'],
        ]);

        $upload = $request->file('file');
        $content = $upload->get();
        $filename = mb_substr($upload->getClientOriginalName(), 0, 255);

        try {
            $job = $this->service->parseAndStage($household, $content, $filename);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'data' => [
                'id' => $job->id,
                'filename' => $job->filename,
                'status' => $job->status,
                'total_rows' => $job->total_rows,
                'items' => $job->items->map(fn ($i) => [
                    'id' => $i->id,
                    'entry_date' => $i->entry_date?->format('Y-m-d'),
                    'label' => $i->label,
                    'amount' => (string) $i->amount,
                    'inferred_type' => $i->inferred_type,
                    'category' => $i->category,
                    'status' => $i->status,
                ]),
            ],
        ], 201);
    }

    /** Upload d'un relevé PDF → extraction locale (pdftotext) + file de validation (§21). */
    public function storePdf(Request $request): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $request->validate([
            'file' => ['required', 'file', 'mimes:pdf', 'max:20480'],
        ]);

        $upload = $request->file('file');
        $filename = mb_substr($upload->getClientOriginalName(), 0, 255);

        // Fichier source conservé (traçabilité §21-6) dans storage/app/imports.
        $stored = $upload->store('imports', 'local');
        $absolute = \Illuminate\Support\Facades\Storage::disk('local')->path($stored);

        try {
            $parser = new PdfStatementParser();
            $rows = $parser->extract($absolute);
            $job = app(CsvImportService::class)->stageRows($household, $rows, $filename, 'pdf', $stored);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'data' => [
                'id' => $job->id,
                'filename' => $job->filename,
                'source' => $job->source,
                'status' => $job->status,
                'total_rows' => $job->total_rows,
                'items' => $job->items->map(fn ($i) => [
                    'id' => $i->id,
                    'entry_date' => $i->entry_date?->format('Y-m-d'),
                    'label' => $i->label,
                    'amount' => (string) $i->amount,
                    'inferred_type' => $i->inferred_type,
                    'category' => $i->category,
                    'status' => $i->status,
                ]),
            ],
        ], 201);
    }

    /** File de validation : lignes en attente / doublons / rejetées d'un job. */
    public function show(Request $request, string $job): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $importJob = ImportJob::where('id', $job)
            ->where('household_id', $household->id)
            ->with('items')
            ->firstOrFail();

        return response()->json(['data' => $importJob]);
    }

    /** Validation humaine : chaque ligne est acceptée ou rejetée explicitement (jamais d'insertion silencieuse). */
    public function confirm(Request $request, string $job): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $importJob = ImportJob::where('id', $job)
            ->where('household_id', $household->id)
            ->firstOrFail();

        $validated = $request->validate([
            'account_id' => ['required', 'uuid'],
            'decisions' => ['nullable', 'array'], // {item_id: 'accept'|'reject'} — absent/vide = acceptation
            'decisions.*' => ['nullable', 'in:accept,reject'],
            'categories' => ['nullable', 'array'], // {item_id: nom|null} — override humain §4B (catégorie existante du foyer)
            'categories.*' => ['nullable', 'string', 'max:100'],
        ]);

        try {
            $results = $this->service->confirm(
                $household,
                $importJob,
                $validated['account_id'],
                $validated['decisions'] ?? [],
                $importJob->source === 'pdf' ? 'pdf' : 'csv',
                $validated['categories'] ?? []
            );
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $results]);
    }
}