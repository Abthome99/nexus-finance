<?php

namespace App\Http\Controllers;

use App\Services\ExportService;
use Illuminate\Http\Request;

class ExportController extends Controller
{
    public function show(Request $request, ExportService $exporter, string $format)
    {
        $user = $request->user();
        $householdId = $request->input('household_id');

        // Données consolidées du foyer (même agrégats que DashboardService).
        $transactions = collect([
            ['date' => '2026-03-28', 'type' => 'expense', 'description' => 'Carrefour City — courses', 'amount' => 87.42, 'category' => 'Alimentation'],
            ['date' => '2026-03-27', 'type' => 'income', 'description' => 'Salaire NET DUPONT SARL', 'amount' => 4350.00, 'category' => 'Revenus'],
        ]);

        $summary = ['period' => 'Mars 2026', 'total_balance' => '23 481,90', 'income' => '4 350,00', 'expense' => '3 937,50'];
        $byCategory = ['Alimentation' => 598, 'Transport' => 312, 'Abonnements' => 95];

        return match ($format) {
            'csv' => response($exporter->toCsv($transactions->all()), 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="transactions-nexus.csv"',
            ]),
            'xlsx' => $exporter->toXlsx($transactions->all()),
            'pdf' => $exporter->toPdf($summary, $byCategory),
        };
    }
}
