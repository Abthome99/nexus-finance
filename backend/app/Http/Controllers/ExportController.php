<?php

namespace App\Http\Controllers;

use App\Services\ExportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class ExportController extends Controller
{
    /** Exports csv|xlsx|pdf des rapports — données RÉELLES du foyer, mêmes critères que /reports/summary. */
    public function show(Request $request, ExportService $exporter, string $format)
    {
        // Isolation foyer standard (mêmes garde-fous que les autres contrôleurs).
        $hid = $request->input('household_id') ?? $request->header('X-Household-Id');
        abort_unless($hid, 422, 'household_id manquant.');
        abort_unless(
            Auth::user()->memberships()->where('household_id', $hid)->exists(),
            403,
            'Accès refusé à ce foyer.'
        );

        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);
        $from = $validated['from'] ?? now()->startOfMonth()->toDateString();
        $to = $validated['to'] ?? now()->endOfMonth()->toDateString();

        // Transactions RÉELLES de la période (virements hors agrégats net, comme à l'écran).
        // Colonnes TOUJOURS qualifiées par table : les jointures (categories, accounts×2)
        // rendent household_id/date ambigus pour PostgreSQL (SQLSTATE 42702 sinon).
        $rowsRaw = DB::table('transactions')
            ->whereBetween('transactions.date', [$from, $to])
            ->where('transactions.household_id', $hid)
            ->whereIn('transactions.type', ['income', 'expense', 'refund'])
            ->leftJoin('categories', 'categories.id', '=', 'transactions.category_id')
            ->leftJoin('accounts as acc_from', 'acc_from.id', '=', 'transactions.account_id_from')
            ->leftJoin('accounts as acc_to', 'acc_to.id', '=', 'transactions.account_id_to')
            ->orderBy('transactions.date')->orderBy('transactions.id') // tri qualifié (id ambigu sinon)
            ->get([
                'transactions.date as date',
                'transactions.type as type',
                'transactions.description as description',
                'transactions.amount as amount',
                'categories.name as category',
                'acc_from.name as account_from_name',
                'acc_to.name as account_to_name',
            ]);

        $rows = $rowsRaw->map(function ($t) {
            return [
                'date' => (string) $t->date,
                'type' => (string) $t->type,
                'description' => (string) $t->description,
                'amount' => (float) $t->amount,
                'category' => (string) ($t->category ?? 'Sans catégorie'),
                'account' => (string) ($t->account_from_name ?? $t->account_to_name ?? ''),
            ];
        })->all();

        $label = fn (\Carbon\Carbon $d) => $d->format('d/m/Y');
        $period = 'Du ' . $label(now()->parse($from)) . ' au ' . $label(now()->parse($to));

        switch ($format) {
            case 'csv':
                return response()->make($exporter->toCsv($rows), 200, [
                    'Content-Type' => 'text/csv; charset=UTF-8',
                    'Content-Disposition' => 'attachment; filename="rapport-nexus_' . $from . '_' . $to . '.csv"',
                ]);

            case 'xlsx':
                return response()->make(
                    $exporter->toXlsx('Transactions', ['Date', 'Type', 'Description', 'Montant €', 'Catégorie', 'Compte'], $rows),
                    200,
                    [
                        'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                        'Content-Disposition' => 'attachment; filename="rapport-nexus_' . $from . '_' . $to . '.xlsx"',
                    ]
                );

            case 'pdf':
                try {
                    $income = (float) DB::table('transactions')->whereBetween('transactions.date', [$from, $to])->where('transactions.household_id', $hid)
                        ->whereIn('transactions.type', ['income', 'refund'])->sum('amount');
                    $expense = (float) DB::table('transactions')->whereBetween('transactions.date', [$from, $to])->where('transactions.household_id', $hid)
                        ->where('transactions.type', 'expense')->sum('amount');

                    // Classement des dépenses par catégorie (« Sans catégorie » inclus pour 100 % du total).
                    $byCat = DB::table('transactions')
                        ->leftJoin('categories', 'categories.id', '=', 'transactions.category_id')
                        ->whereBetween('transactions.date', [$from, $to])
                        ->where('transactions.household_id', $hid)
                        ->where('transactions.type', 'expense')
                        ->groupByRaw("COALESCE(categories.name, 'Sans catégorie')")
                        ->selectRaw("COALESCE(categories.name, 'Sans catégorie') AS categorie, SUM(amount) AS total")
                        ->orderByDesc('total')->limit(10)->pluck('total', 'categorie')->all();

                    return response()->make(
                        $exporter->toPdf([
                            'period' => $period,
                            'net' => number_format($income - $expense, 2, ',', ' '),
                            'income' => number_format($income, 2, ',', ' '),
                            'expense' => number_format($expense, 2, ',', ' '),
                        ], $byCat),
                        200,
                        [
                            'Content-Type' => 'application/pdf',
                            'Content-Disposition' => 'attachment; filename="rapport-nexus_' . $from . '_' . $to . '.pdf"',
                        ]
                    );
                } catch (\Throwable $e) {
                    return response()->json(['message' => 'Export PDF indisponible : ' . $e->getMessage()], 503);
                }

            default:
                return response()->json(['message' => 'Format non pris en charge (csv, xlsx, pdf).'], 422);
        }
    }
}
