<?php

namespace App\Modules\Accounting\Http\Controllers;

use App\Models\User;
use App\Modules\Accounting\Services\JournalWriter;
use App\Modules\Workspaces\Services\HouseholdResolver;
use Illuminate\Http\Request;
use InvalidArgumentException;

class JournalController
{
    public function __construct(
        private readonly HouseholdResolver $resolver,
        private readonly JournalWriter $writer,
    ) {}

    /** Écrire une écriture comptable équilibrée dans le foyer courant. */
    public function store(Request $request): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $validated = $request->validate([
            'entry_date'  => ['required', 'date'],
            'description' => ['nullable', 'string', 'max:1000'],
            'lines'       => ['required', 'array', 'min:2'],
            'lines.*.account_code' => ['required', 'string', 'max:64'],
            'lines.*.debit'   => ['nullable', 'numeric', 'min:0.01'],
            'lines.*.credit'  => ['nullable', 'numeric', 'min:0.01'],
            'lines.*.label'   => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $journal = $this->writer->write(
                $household,
                $validated['lines'],
                $validated['entry_date'],
                $validated['description'] ?? null,
                'manual'
            );
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $journal->load('lines')], 201);
    }

    /** Lire les écritures du foyer courant (isolation garantie par le resolver). */
    public function index(Request $request): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $journals = $household->journals()->with('lines')->orderBy('entry_date', 'desc')->get();

        return response()->json(['data' => $journals]);
    }
}