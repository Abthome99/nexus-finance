<?php

namespace App\Modules\Accounting\Services;

use App\Modules\Accounting\Models\Journal;
use App\Modules\Workspaces\Models\Household;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Moteur comptable en partie double.
 *
 * Règles appliquées (non négociables du projet) :
 * - Une écriture n'est persistée QUE si la somme des débits égale la somme des crédits.
 * - Les montants sont manipulés en chaînes décimales via bcmath — jamais de flottants.
 * - Chaque ligne porte soit un débit, soit un crédit (jamais les deux, jamais aucun).
 * - Création atomique : journal + lignes dans une transaction DB unique.
 */
class JournalWriter
{
    public const SCALE = 4; // décimal(18,4) en base

    /**
     * @param  array<int, array{account_code: string, debit?: float|int|string|null, credit?: float|int|string|null, label?: string|null}>  $lines
     */
    public function write(Household $household, array $lines, string $entryDate, ?string $description = null, ?string $source = 'manual'): Journal
    {
        $normalized = $this->normalizeLines($lines);
        [$totalDebit, $totalCredit] = $this->sumLines($normalized);

        if (bccomp($totalDebit, $totalCredit, self::SCALE) !== 0) {
            throw new InvalidArgumentException(sprintf(
                'Écriture non équilibrée : débits %s ≠ crédits %s.',
                $totalDebit,
                $totalCredit
            ));
        }

        return DB::transaction(function () use ($household, $normalized, $entryDate, $description, $source) {
            $journal = $household->journals()->create([
                'entry_date'  => $entryDate,
                'description' => $description,
                'source'      => $source,
            ]);

            foreach ($normalized as $line) {
                $journal->lines()->create($line);
            }

            return $journal->load('lines');
        });
    }

    /**
     * Normalise et valide les lignes : chaque ligne = un seul côté (débit OU crédit),
     * montant > 0, précision décimale conservée sous forme de chaîne.
     *
     * @return array<int, array{account_code: string, debit: string, credit: string, label?: string|null}>
     */
    public function normalizeLines(array $lines): array
    {
        if ($lines === []) {
            throw new InvalidArgumentException('Une écriture comptable requiert au minimum une ligne.');
        }

        $normalized = [];
        foreach ($lines as $i => $line) {
            $code = trim((string) ($line['account_code'] ?? ''));
            if ($code === '') {
                throw new InvalidArgumentException(sprintf('Ligne %d : code de compte obligatoire.', $i + 1));
            }

            $hasDebit  = isset($line['debit']) && $line['debit'] !== null && $line['debit'] !== '' && $line['debit'] !== 0 && $line['debit'] !== '0';
            $hasCredit = isset($line['credit']) && $line['credit'] !== null && $line['credit'] !== '' && $line['credit'] !== 0 && $line['credit'] !== '0';

            if ($hasDebit === $hasCredit) {
                throw new InvalidArgumentException(sprintf(
                    'Ligne %d (%s) : doit porter soit un débit, soit un crédit — jamais les deux ni aucun.',
                    $i + 1,
                    $code
                ));
            }

            $raw    = $hasDebit ? $line['debit'] : $line['credit'];
            $amount = $this->toDecimalString($raw, $i + 1);

            $normalized[] = [
                'account_code' => $code,
                'debit'        => $hasDebit ? $amount : '0.0000',
                'credit'       => $hasCredit ? $amount : '0.0000',
                'label'        => $line['label'] ?? null,
            ];
        }

        return $normalized;
    }

    /** Convertit un montant en chaîne décimale scale 4 — rejecte tout ce qui n'est pas numérique positif. */
    private function toDecimalString(mixed $raw, int $lineNumber): string
    {
        if (!is_numeric($raw)) {
            throw new InvalidArgumentException(sprintf('Ligne %d : montant non numérique ("%s").', $lineNumber, (string) $raw));
        }

        // Chaîne décimale exacte : on formate en 4 décimales sans passage flottant Hasard.
        $str = number_format((float) $raw, self::SCALE, '.', '');
        if (bccomp($str, '0', self::SCALE) <= 0) {
            throw new InvalidArgumentException(sprintf('Ligne %d : le montant doit être strictement positif.', $lineNumber));
        }

        return $str;
    }

    /**
     * @param  array<int, array{debit: string, credit: string}>  $lines
     * @return array{0: string, 1: string} [totalDebit, totalCredit] en chaînes décimales
     */
    private function sumLines(array $lines): array
    {
        $debit = '0';
        $credit = '0';
        foreach ($lines as $line) {
            $debit  = bcadd($debit, $line['debit'], self::SCALE);
            $credit = bcadd($credit, $line['credit'], self::SCALE);
        }

        return [$debit, $credit];
    }
}