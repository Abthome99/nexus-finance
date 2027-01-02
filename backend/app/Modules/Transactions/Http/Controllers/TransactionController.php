<?php

namespace App\Modules\Transactions\Http\Controllers;

use App\Models\User;
use App\Modules\Transactions\Models\Transaction;
use App\Modules\Transactions\Services\TransactionService;
use App\Modules\Workspaces\Services\HouseholdResolver;
use Illuminate\Http\Request;
use InvalidArgumentException;

class TransactionController
{
    public function __construct(
        private readonly HouseholdResolver $resolver,
        private readonly TransactionService $service,
    ) {}

    /** Liste des transactions du foyer (isolation garantie). */
    public function index(Request $request): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        // Filtre optionnel project_id : historique financier d'un projet (§4A volet 7).
        $query = Transaction::query()->where('household_id', $household->id);
        if ($request->filled('project_id')) {
            $query->where('project_id', $request->query('project_id'));
        }

        $transactions = $query
            ->orderBy('entry_date', 'desc')
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json(['data' => $transactions]);
    }

    /** Créer une transaction — écriture comptable équilibrée générée automatiquement. */
    public function store(Request $request): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $validated = $request->validate([
            'type'          => ['required', 'in:'.implode(',', Transaction::TYPES)],
            'amount'        => ['required', 'numeric', 'min:0.01'],
            'account_id'    => ['required', 'uuid'],
            'account_id_to' => ['nullable', 'uuid'],
            'entry_date'    => ['required', 'date'],
            'description'   => ['nullable', 'string', 'max:500'],
            'category'      => ['nullable', 'string', 'max:100'],
            'source'        => ['nullable', 'string', 'max:30'],
            'project_id'    => ['nullable', 'uuid'], // rattachement projet (§4A volet 7) — appartenance au foyer vérifiée par le service
            'payment_stage' => ['nullable', 'in:' . implode(',', Transaction::PAYMENT_STAGES)], // acompte|solde (§4A volet 7)
        ]);

        try {
            $transaction = $this->service->create($household, $validated);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $transaction], 201);
    }
}