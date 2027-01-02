<?php

namespace App\Modules\Exports\Http\Controllers;

use App\Models\User;
use App\Modules\Exports\Services\ExportService;
use App\Modules\Exports\Services\ReportExportService;
use App\Modules\Workspaces\Services\HouseholdResolver;
use Illuminate\Http\Request;

class ExportController
{
    public function __construct(
        private readonly HouseholdResolver $resolver,
        private readonly ExportService $service,
        private readonly ReportExportService $reportExport,
    ) {}

    /** Export réel des transactions du foyer : CSV (BOM + ';') ou XLSX OOXML ou PDF, fenêtre from/to + filtres optionnels (§5). */
    public function transactions(Request $request): \Illuminate\Http\Response
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $validated = $request->validate([
            'format' => ['required', 'in:csv,xlsx,pdf'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            // Filtres §5 (optionnels, rétrocompatibles) : compte / catégorie / type.
            'account_id' => ['nullable', 'uuid'],
            'category' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', 'in:revenu,depense,virement,remboursement'],
        ]);

        $from = $validated['from'] ?? null;
        $to = $validated['to'] ?? null;
        $filters = [
            'account_id' => $validated['account_id'] ?? null,
            'category' => $validated['category'] ?? null,
            'type' => $validated['type'] ?? null,
        ];

        if ($validated['format'] === 'csv') {
            $content = $this->service->csv($household, $from, $to, $filters);

            return response($content, 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="transactions.csv"',
            ]);
        }

        if ($validated['format'] === 'pdf') {
            $content = $this->service->pdf($household, $from, $to, $filters);

            return response($content, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="transactions.pdf"',
            ]);
        }

        $content = $this->service->xlsx($household, $from, $to, $filters);

        return response($content, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="transactions.xlsx"',
        ]);
    }

    /**
     * Export d'un RAPPORT (§4) : kind = monthly|yearly|category|income|accounts, format csv|xlsx|pdf.
     * S'appuie sur ReportExportService → données RÉELLES via ReportsService (mêmes règles que le Dashboard, §7).
     * Filtres §5 : preset/période + compte/catégorie/type (+ année pour le bilan annuel).
     */
    public function report(Request $request): \Illuminate\Http\Response
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $validated = $request->validate([
            'kind' => ['required', 'in:monthly,yearly,category,income,accounts'],
            'format' => ['required', 'in:csv,xlsx,pdf'],
            'preset' => ['nullable', 'in:day,week,month,quarter,year'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'account_id' => ['nullable', 'uuid'],
            'category' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', 'in:revenu,depense,virement,remboursement'],
            'year' => ['nullable', 'integer', 'min:2000', 'max:2100'],
        ]);

        $filters = [
            'preset' => $validated['preset'] ?? null,
            'from' => $validated['from'] ?? null,
            'to' => $validated['to'] ?? null,
            'account_id' => $validated['account_id'] ?? null,
            'category' => $validated['category'] ?? null,
            'type' => $validated['type'] ?? null,
            'year' => isset($validated['year']) ? (int) $validated['year'] : null,
        ];

        $result = $this->reportExport->export($validated['kind'], $validated['format'], $household, $filters);

        return response($result['content'], 200, [
            'Content-Type' => $result['mime'],
            'Content-Disposition' => 'attachment; filename="' . $result['filename'] . '"',
        ]);
    }
}