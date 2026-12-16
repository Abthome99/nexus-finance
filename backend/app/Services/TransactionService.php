<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Household;
use App\Models\Transaction;
use InvalidArgumentException;

class TransactionService
{
    public function __construct(private AccountingEngine $engine)
    {
    }

    /**
     * Crée une transaction ET son écriture comptable partie double associée.
     *
     * Règles d'encaissement/décaissement :
     *  - income   : Débit compte source (cash/banque) / Crédit compte Revenus
     *  - expense  : Débit compte Dépenses / Crédit compte source
     *  - transfer : Débit compte destination / Crédit compte source
     *  - refund   : Inverse de l'écriture d'origine (source comptable opposée)
     */
    /**
     * Enregistre l'écriture partie double équilibrée associée à une opération.
     * Retourne le Journal posté ; la ligne Transaction est créée par le contrôleur
     * qui la lie à la première écriture (journal_line_id).
     */
    public function record(Household $household, array $data): \App\Models\Journal
    {
        $type = $data['type'];
        $amount = number_format((float) $data['amount'], 4, '.', '');

        if (bccomp($amount, '0', 4) <= 0) {
            throw new InvalidArgumentException('Le montant doit être strictement positif.');
        }

        return $this->engine->postJournal($household, [
            'date' => $data['date'],
            'description' => $data['description'],
            'source' => $data['source'] ?? 'manual',
            'external_ref' => $data['external_ref'] ?? null,
            'lines' => $this->buildLines($household, $type, $amount, $data),
        ]);
    }

    private function buildLines(Household $h, string $type, string $amount, array $d): array
    {
        switch ($type) {
            case 'income':
                return [
                    ['account_id' => $d['account_to_id'], 'debit' => $amount, 'credit' => 0],
                    ['account_id' => self::resolveIncomeAccount($h), 'debit' => 0, 'credit' => $amount],
                ];
            case 'expense':
                return [
                    ['account_id' => self::resolveExpenseAccount($h, $d), 'debit' => $amount, 'credit' => 0],
                    ['account_id' => $d['account_from_id'], 'debit' => 0, 'credit' => $amount],
                ];
            case 'transfer':
                return [
                    ['account_id' => $d['account_to_id'], 'debit' => $amount, 'credit' => 0],
                    ['account_id' => $d['account_from_id'], 'debit' => 0, 'credit' => $amount],
                ];
            case 'refund':
                // Remboursement = inverse de la dépense d'origine (même compte crédit).
                return [
                    ['account_id' => $d['account_from_id'], 'debit' => 0, 'credit' => $amount],
                    ['account_id' => $d['refund_account_id'] ?? self::resolveIncomeAccount($h), 'debit' => $amount, 'credit' => 0],
                ];
            default:
                throw new InvalidArgumentException("Type de transaction inconnu : {$type}");
        }
    }

    /** Résolution du compte de revenu par défaut (compte système réel du plan comptable). */
    public static function resolveIncomeAccount(Household $h): string
    {
        return \App\Models\ChartOfAccount::firstOrCreate(
            ['code' => '790'],
            ['name' => 'Revenus divers', 'type' => 'income', 'is_system' => true]
        )->id;
    }

    /** Résolution du compte de dépense : catégorie fournie sinon compte système par défaut. */
    public static function resolveExpenseAccount(Household $h, array $d): string
    {
        if (!empty($d['category_account_id'])) {
            return $d['category_account_id'];
        }

        return \App\Models\ChartOfAccount::firstOrCreate(
            ['code' => '600'],
            ['name' => 'Dépenses courantes', 'type' => 'expense', 'is_system' => true]
        )->id;
    }
}
