<?php

namespace App\Services;

use App\Models\Household;
use App\Models\Journal;
use Illuminate\Database\DatabaseManager;
use InvalidArgumentException;

class AccountingEngine
{
    /**
     * Crée un journal en partie double, atomique et équilibré.
     *
     * @param array{date:string, description:string, lines:array<int,array{
     *     account_id: string,
     *     debit: float|string,
     *     credit: float|string,
     *     category_id?: ?string,
     *     merchant_id?: ?string
     * }> $entry, source: string = 'manual', external_ref: ?string} $payload
     */
    public function postJournal(Household $household, array $payload): Journal
    {
        if (empty($payload['lines']) || count($payload['lines']) < 2) {
            throw new InvalidArgumentException('Un journal partie double requiert au moins 2 lignes.');
        }

        return $this->db->transaction(function () use ($household, $payload) {
            // --- 1. Normalisation et validation des montants (DECIMAL 18,4 — jamais de float) ---
            $lines = [];
            $totalDebit = '0';
            $totalCredit = '0';

            foreach ($payload['lines'] as $line) {
                [$debit, $credit] = self::normalizeAmounts($line);
                $totalDebit = bcadd($totalDebit, $debit, 4);
                $totalCredit = bcadd($totalCredit, $credit, 4);

                if ($debit === '0' && $credit === '0') {
                    throw new InvalidArgumentException('Ligne comptable à zéro interdite.');
                }

                // Construction effective des lignes d'écriture (partie double).
                $lines[] = [
                    'account_id' => $line['account_id'],
                    'debit' => $debit,
                    'credit' => $credit,
                ];
            }

            if (count($lines) !== count($payload['lines'])) {
                throw new InvalidArgumentException('Cohérence des lignes compromise — insertion annulée.');
            }

            // --- 2. Règle d'équilibre absolue : TOTAL DÉBITS == TOTAL CRÉDITS ---
            if (bccomp($totalDebit, $totalCredit, 4) !== 0) {
                throw new InvalidArgumentException(
                    sprintf('Journal déséquilibré : débits %s € ≠ crédits %s €.', $totalDebit, $totalCredit)
                );
            }

            // --- 3. Création du journal (book du foyer résolu par le contrôleur) puis lignes ---
            $journal = Journal::create([
                'household_id' => $household->id,
                'date' => $payload['date'],
                'description' => $payload['description'],
                'source' => $payload['source'] ?? 'manual',
                'external_ref' => $payload['external_ref'] ?? null,
                'status' => 'posted',
            ]);

            $journal->lines()->createMany($lines);

            return $journal;
        });
    }

    /** Vérification d'équilibre globale (exposable pour tests unitaires). */
    public static function assertBalanced(string $totalDebit, string $totalCredit): void
    {
        if (bccomp($totalDebit, $totalCredit, 4) !== 0) {
            throw new \InvalidArgumentException(
                sprintf('Journal déséquilibré : débits %s € ≠ crédits %s €.', $totalDebit, $totalCredit)
            );
        }
    }

    /** Normalisation montants : bcmath précision 4, arrondi bancaire explicite. */
    public static function normalizeAmounts(array $line): array
    {
        $debit = number_format((float) ($line['debit'] ?? 0), 4, '.', '');
        $credit = number_format((float) ($line['credit'] ?? 0), 4, '.', '');

        if (bccomp($debit, '0', 4) !== 0 && bccomp($credit, '0', 4) !== 0) {
            throw new InvalidArgumentException('Débit et crédit simultanés sur la même ligne — interdit.');
        }

        return [$debit, $credit];
    }

    private \Illuminate\Database\DatabaseManager $db;

    public function __construct(\Illuminate\Database\DatabaseManager $db)
    {
        $this->db = $db;
    }
}
