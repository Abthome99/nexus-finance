<?php

namespace App\Services;

class ImportService
{
    /**
     * Normalise un libellé commerçant pour le matching automatique
     * (identique à la colonne merchants.normalized_name) : minuscules,
     * sans accents ni caractères spéciaux.
     */
    public static function normalizeMerchant(string $raw): string
    {
        $normalized = mb_strtolower(trim($raw));
        // Suppression des accents simples courants en français.
        $map = ['à' => 'a', 'â' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e',
                'ë' => 'e', 'ù' => 'u', 'û' => 'u', 'ç' => 'c', 'ô' => 'o', 'î' => 'i'];
        $normalized = strtr($normalized, $map);

        return preg_replace('/[^a-z0-9 ]/', '', $normalized);
    }

    /**
     * Parse un fichier CSV bancaire vers des lignes transactionnelles.
     * Colonnes attendues (mapping configurable) : date, description, montant.
     *
     * @return array<int, array{date:string, description:string, amount:float, external_ref:string}> Lignes valides
     */
    public static function parseCsv(string $csvContent, array $columnMap = []): array
    {
        // Mapping par défaut : premier format courant français (BNP/SG/Caisse d'Épargne).
        $map = ['date' => 0, 'description' => 1, 'amount' => 2] + ($columnMap ?? []);

        $rows = array_map('str_getcsv', explode("\n", trim($csvContent)));
        $valid = [];

        foreach ($rows as $i => $row) {
            // Ignorer l'en-tête éventuel.
            if (stripos((string) ($row[$map['date']] ?? ''), 'date') !== false && $i === 0) {
                continue;
            }

            $rawDate = trim((string) ($row[$map['date']] ?? ''));
            $rawDesc = trim((string) ($row[$map['description']] ?? ''));
            $rawAmount = trim((string) ($row[$map['amount']] ?? ''));

            // Date : formats DD/MM/YYYY ou YYYY-MM-DD.
            $date = preg_match('#^(\d{2})/(\d{2})/(\d{4})$#', $rawDate, $m)
                ? "{$m[3]}-{$m[2]}-{$m[1]}"
                : (preg_match('/^\d{4}-\d{2}-\d{2}$/') ? $rawDate : '');

            // Montant : virgule décimale française ou point.
            $amount = (float) str_replace([',', ' '], ['.'], $rawAmount);

            if ($date === '' || $amount === 0.0) {
                continue; // ligne rejetée silencieusement, loggé côté contrôleur
            }

            $valid[] = [
                'date' => $date,
                'description' => mb_substr($rawDesc, 0, 255),
                'amount' => round(abs($amount), 4),
                // Clé d'idempotence : hash date+description+montant → jamais de doublon au ré-import.
                'external_ref' => sha1($date . '|' . mb_strtolower($rawDesc) . '|' . number_format($amount, 2, '.', '')),
            ];
        }

        return $valid;
    }

    /**
     * Insertion idempotente : la contrainte unique (source, external_ref)
     * des tables transactions/journals garantit qu'un même relevé ne peut pas être importé deux fois.
     */
    public function insertUnique(string $householdId, array $line): bool
    {
        return \Illuminate\Support\Facades\DB::transaction(function () use ($householdId, $line) {
            // Déjà présent ? → ignoré proprement (pas d'exception utilisateur).
            if (\App\Models\Transaction::where('source', 'csv_import')
                    ->where('external_ref', $line['external_ref'])->exists()) {
                return false;
            }

            \App\Models\Transaction::create([
                'household_id' => $householdId,
                'date' => $line['date'],
                'type' => $line['amount'] >= 0 ? 'income' : 'expense',
                'account_id_from' => null, // compte cible résolu par mapping/utilisateur
                'amount' => abs($line['amount']),
                'description' => $line['description'],
                'source' => 'csv_import',
                'external_ref' => $line['external_ref'],
                'created_by' => auth()->id(),
            ]);

            return true;
        });
    }
}
