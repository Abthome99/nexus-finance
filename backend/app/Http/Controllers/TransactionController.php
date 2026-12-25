<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Household;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;

class TransactionController extends Controller
{
    private function resolveHousehold(Request $request): Household
    {
        $hid = $request->input('household_id') ?? $request->header('X-Household-Id');
        abort_unless($hid, 422, 'household_id manquant.');
        abort_unless(
            Auth::user()->memberships()->where('household_id', $hid)->exists(),
            403, 'Accès refusé à ce foyer.'
        );
        return Household::findOrFail($hid);
    }

    /** Liste filtrée (période, type, catégorie) — voided exclues par défaut. */
    public function index(Request $request)
    {
        $household = $this->resolveHousehold($request);

        $query = $household->transactions()
            ->when(! $request->boolean('include_voided'), fn ($q) => $q->where('status', 'posted'))
            ->when($request->filled('date_from'), fn ($q) => $q->where('date', '>=', $request->date('date_from')))
            ->when($request->filled('date_to'), fn ($q) => $q->where('date', '<=', $request->date('date_to')))
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->string('type')))
            ->when($request->filled('category_id'), fn ($q) => $q->where('category_id', $request->uuid('category_id')))
        ->when($request->filled('search'), function ($q) use ($request) {
            $term = trim((string) $request->string('search'));
            $q->where(function ($sub) use ($term) {
                $sub->where('description', 'ILIKE', '%' . $term . '%')
                    ->orWhere('amount', '=', (float) $term);
            });
        })
            ->latest('date')->latest('id');

        return response()->json([
            'data' => $query->paginate(min(200, (int) $request->input('per_page', 50))),
        ]);
    }

    /**
     * Enregistre une transaction ET son écriture partie double équilibrée.
     * Clés attendues par TransactionService : account_to_id / account_from_id selon type.
     */
    public function store(Request $request)
    {
        $household = $this->resolveHousehold($request);

        $rules = [
            'type' => 'required|in:income,expense,transfer,refund',
            'date' => 'required|date',
            'amount' => 'required|numeric|min:0.01|max:999999999',
            'description' => 'nullable|string|max:255',
            'category_id' => 'nullable|uuid|exists:categories,id',
            'account_to_id' => 'nullable|uuid|exists:accounts,id',
            'account_from_id' => 'nullable|uuid|exists:accounts,id',
        ];
        $data = $request->validate($rules);

        // Les comptes cités doivent appartenir au foyer du demandeur.
        foreach (['account_to_id', 'account_from_id'] as $key) {
            if (! empty($data[$key])) {
                abort_unless(
                    \App\Models\Account::where('id', $data[$key])->where('household_id', $household->id)->exists(),
                    403, "Le compte {$key} n'appartient pas à ce foyer."
                );
            }
        }

        $type = $data['type'];
        if (in_array($type, ['income', 'transfer'], true) && empty($data['account_to_id'])) {
            throw new InvalidArgumentException('account_to_id est requis pour un revenu ou un virement.');
        }
        if (in_array($type, ['expense', 'refund'], true) && empty($data['account_from_id'])) {
            throw new InvalidArgumentException('account_from_id est requis pour une dépense ou un remboursement.');
        }

        // Description obligatoire en base : repli standard selon le type.
        $description = $data['description'] ?? match ($type) {
            'income' => 'Revenu', 'expense' => 'Dépense', 'transfer' => 'Virement', 'refund' => 'Remboursement',
        };

        // Catégorie : doit appartenir au foyer (validation métier stricte).
        if (! empty($data['category_id'])) {
            abort_unless(
                Category::where('id', $data['category_id'])->where('household_id', $household->id)->exists(),
                403, 'Catégorie hors foyer.'
            );
        }

        try {
            // Atomicité complète : écriture comptable + ligne transaction dans une seule transaction DB.
            $result = \Illuminate\Support\Facades\DB::transaction(function () use ($household, $type, $data, $description) {
                $journal = app(\App\Services\TransactionService::class)->record($household, [
                    'type' => $type,
                    'date' => $data['date'],
                    'amount' => $data['amount'],
                    'description' => $description,
                    'account_to_id' => $data['account_to_id'] ?? null,
                    'account_from_id' => $data['account_from_id'] ?? null,
                ]);

                $firstLineId = \App\Models\JournalLine::where('journal_id', $journal->id)->orderBy('id')->value('id');

                $transaction = $household->transactions()->create([
                    'date' => $data['date'],
                    'type' => $type,
                    'amount' => $data['amount'],
                    'description' => $description,
                    'category_id' => $data['category_id'] ?? null,
                    'account_to_id' => $data['account_to_id'] ?? null,
                    'account_from_id' => $data['account_from_id'] ?? null,
                    'journal_line_id' => $firstLineId,
                    'status' => 'posted',
                    'created_by' => Auth::id(),
                ]);

                return ['journal' => $journal, 'transaction' => $transaction];
            });
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $journal = $result['journal'];
        $transaction = $result['transaction'];

        return response()->json([
            'transaction' => $transaction,
            'journal_id' => $journal->id,
            'balanced' => $journal->isBalanced(),
        ], 201);
    }

    /**
     * Modification simple d'une transaction postée (catégorie, description, date).
     * Ne touche pas aux écritures comptables : seule la ligne métier est mise à jour.
     */
    public function update(Request $request, \App\Models\Transaction $transaction)
    {
        $household = $this->resolveHousehold($request);
        abort_unless($transaction->household_id === $household->id, 403);

        $data = $request->validate([
            'category_id' => ['nullable', 'uuid'],
            'description' => ['sometimes', 'string', 'max:255'],
            'date'        => ['sometimes', 'date'],
        ]);

        if (! empty($data['category_id'])) {
            abort_unless(
                Category::where('id', $data['category_id'])->where('household_id', $household->id)->exists(),
                403, 'Catégorie hors foyer.'
            );
        }

        $transaction->update(array_filter($data, fn ($v) => $v !== null && $v !== ''));
        return response()->json($transaction->fresh());
    }

    /**
     * Attribution groupée d'une catégorie à plusieurs transactions sélectionnées.
     * categories nullables : category_id=null retire la catégorie.
     */
    public function bulkCategory(Request $request)
    {
        $household = $this->resolveHousehold($request);

        $data = $request->validate([
            'transaction_ids' => ['required', 'array', 'min:1', 'max:500'],
            'transaction_ids.*' => ['integer'],
            'category_id'     => ['nullable', 'uuid'],
        ]);

        if (! empty($data['category_id'])) {
            abort_unless(
                Category::where('id', $data['category_id'])->where('household_id', $household->id)->exists(),
                403, 'Catégorie hors foyer.'
            );
        }

        $query = \App\Models\Transaction::whereIn('id', $data['transaction_ids'])
            ->where('household_id', $household->id);

        $updated = $query->update(['category_id' => $data['category_id']]);

        return response()->json(['updated' => (int) $updated, 'requested' => count($data['transaction_ids'])]);
    }

    /**
     * Annulation groupée : même logique comptable que destroy() (audit préservé),
     * exécutée en une seule transaction DB pour toutes les transactions sélectionnées.
     */
    public function bulkVoid(Request $request)
    {
        $household = $this->resolveHousehold($request);

        $data = $request->validate([
            'transaction_ids' => ['required', 'array', 'min:1', 'max:500'],
            'transaction_ids.*' => ['integer'],
        ]);

        $voided = \Illuminate\Support\Facades\DB::transaction(function () use ($household, $data) {
            $txs = \App\Models\Transaction::whereIn('id', $data['transaction_ids'])
                ->where('household_id', $household->id)
                ->where('status', '!=', 'voided')
                ->get();

            foreach ($txs as $t) {
                $t->update(['status' => 'voided']);
                if ($t->journal_line_id) {
                    $line = \App\Models\JournalLine::find($t->journal_line_id);
                    if ($line) {
                        \App\Models\Journal::where('id', $line->journal_id)->update(['status' => 'voided']);
                    }
                }
            }
            return count($txs);
        });

        return response()->json(['voided' => (int) $voided, 'requested' => count($data['transaction_ids'])]);
    }

    /**
     * Annulation comptable (jamais de suppression dure) :
     * transaction status=voided + journal status=voided, dans une transaction DB.
     */
    public function destroy(Request $request, \App\Models\Transaction $transaction)
    {
        $household = $this->resolveHousehold($request);
        abort_unless($transaction->household_id === $household->id, 403);

        \Illuminate\Support\Facades\DB::transaction(function () use ($transaction) {
            $transaction->update(['status' => 'voided']);

            // Annulation de la ligne et du journal associés (piste d'audit préservée).
            if ($transaction->journal_line_id) {
                $line = \App\Models\JournalLine::find($transaction->journal_line_id);
                if ($line) {
                    \App\Models\Journal::where('id', $line->journal_id)->update(['status' => 'voided']);
                }
            }
        });

        return response()->json($transaction->fresh());
    }
}
