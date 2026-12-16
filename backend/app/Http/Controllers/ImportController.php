<?php

namespace App\Http\Controllers;

use App\Services\ImportService;
use Illuminate\Http\Request;

class ImportController extends Controller
{
    public function store(Request $request, ImportService $importer)
    {
        $request->validate([
            'file' => 'required|file|mimes:csv,txt|max:5120', // 5 Mo max : protections basiques
        ]);

        $householdId = $request->input('household_id');
        abort_unless($request->user()->memberships()->where('household_id', $householdId)->exists(), 403);

        $csvContent = file_get_contents($request->file('file')->getRealPath());
        // Détecter l'encodage latin-1 vs utf-8 des relevés bancaires français.
        if (! mb_check_encoding($csvContent, 'UTF-8')) {
            $csvContent = mb_convert_encoding($csvContent, 'UTF-8', 'ISO-8859-1');
        }

        $lines = ImportService::parseCsv($csvContent);
        $imported = 0;
        $skippedDuplicates = 0;

        foreach ($lines as $line) {
            $importer->insertUnique($householdId, $line)
                ? $imported++
                : $skippedDuplicates++;
        }

        return response()->json([
            'imported' => $imported,
            'skipped_duplicates' => $skippedDuplicates,
            'rejected_lines' => count(file($request->file('file')->getRealPath())) - count($lines),
        ]);
    }
}
