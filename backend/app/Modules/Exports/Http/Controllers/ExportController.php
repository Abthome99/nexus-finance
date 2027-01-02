<?php

namespace App\Modules\Exports\Http\Controllers;

use App\Models\User;
use App\Modules\Exports\Services\ExportService;
use App\Modules\Workspaces\Services\HouseholdResolver;
use Illuminate\Http\Request;

class ExportController
{
    public function __construct(
        private readonly HouseholdResolver $resolver,
        private readonly ExportService $service,
    ) {}

    /** Export réel des transactions du foyer : CSV (BOM + ';') ou XLSX OOXML, fenêtre from/to optionnelle. */
    public function transactions(Request $request): \Illuminate\Http\Response
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $validated = $request->validate([
            'format' => ['required', 'in:csv,xlsx,pdf'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        $from = $validated['from'] ?? null;
        $to = $validated['to'] ?? null;

        if ($validated['format'] === 'csv') {
            $content = $this->service->csv($household, $from, $to);

            return response($content, 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="transactions.csv"',
            ]);
        }

        if ($validated['format'] === 'pdf') {
            $content = $this->service->pdf($household, $from, $to);

            return response($content, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="transactions.pdf"',
            ]);
        }

        $content = $this->service->xlsx($household, $from, $to);

        return response($content, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="transactions.xlsx"',
        ]);
    }
}