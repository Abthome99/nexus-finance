<?php

namespace App\Modules\Transactions\Services;

use App\Modules\Accounts\Models\Account;
use App\Modules\Accounting\Models\JournalLine;
use App\Modules\Accounting\Services\JournalWriter;
use App\Modules\Transactions\Models\Transaction;
use App\Modules\Workspaces\Models\Household;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Service central des transactions : chaque opération génère une écriture
 * comptable ÉQUILIBRÉE via JournalWriter (partie double garantie par construction).
 *
 * Règles métier non négociables :
 * - Virements internes : deux comptes du même foyer, JAMAIS comptés comme revenu/dépense.
 * - Remboursement de crédit : sortie du compte, sans créer de dépense de consommation.
 * - Montants décimaux (chaîne bcmath), jamais de flottants.
 */
class TransactionService
{
    // Codes ledger des comptes de résultat (chart of accounts minimal v1).
    public const PL_REVENUE = 'PL-REVENUE';
    public const PL_EXPENSE = 'PL-DEPENSE';
    public const PL_REIMBURSEMENT = 'PL-REMBOURSEMENT';

    public function __construct(private readonly JournalWriter $writer) {}

    /**
     * @param  array{type: string, amount: float|string, account_id: string, account_id_to?: string|null, entry_date: string, description?: string|null, category?: string|null, source?: string, project_id?: string|null}  $data
     */
    public function create(Household $household, array $data): Transaction
    {
        $type = $data['type'] ?? null;
        if (!in_array($type, Transaction::TYPES, true)) {
            throw new InvalidArgumentException('Type de transaction invalide (revenu|depense|virement|remboursement).');
        }

        $amount = $this->toDecimalString($data['amount'] ?? null);

        // Rattachement projet (§4A volet 7) : le projet doit appartenir AU foyer courant,
        // sinon on refuse — jamais de liaison inter-foyer (règle 3).
        $projectId = $data['project_id'] ?? null;
        if ($projectId !== null) {
            $projectExists = \App\Modules\Projects\Models\Project::query()
                ->where('id', $projectId)
                ->where('household_id', $household->id)
                ->exists();
            if (!$projectExists) {
                throw new InvalidArgumentException('Projet introuvable dans ce foyer : rattachement impossible.');
            }
        }

        return DB::transaction(function () use ($household, $data, $type, $amount, $projectId) {
            $account = Account::query()
                ->where('id', $data['account_id'])
                ->where('household_id', $household->id)
                ->firstOrFail();

            $accountIdTo = null;
            $accountTo = null;
            if ($type === 'virement') {
                $accountIdTo = $data['account_id_to'] ?? null;
                if (!$accountIdTo || $accountIdTo === $account->id) {
                    throw new InvalidArgumentException('Un virement nécessite un compte de destination différent du compte source.');
                }
                $accountTo = Account::query()
                    ->where('id', $accountIdTo)
                    ->where('household_id', $household->id)
                    ->firstOrFail();
            }

            // 1) Écriture comptable équilibrée (le moteur refuse tout déséquilibre).
            $lines = $this->buildLines($type, $account, $accountTo, $amount);
            $journal = $this->writer->write(
                $household,
                $lines,
                $data['entry_date'],
                $data['description'] ?? ('Transaction '.ucfirst($type)),
                $data['source'] ?? 'manual'
            );

            // 2) Ligne comptable rattachée au compte principal (traçabilité).
            $mainLine = collect($journal->lines)->firstWhere('account_code', $account->account_code);

            // 3) Transaction tracée, liée à son écriture.
            $transaction = Transaction::create([
                'household_id'    => $household->id,
                'account_id'      => $account->id,
                'account_id_to'   => $accountIdTo,
                'type'            => $type,
                'amount'          => $amount,
                'entry_date'      => $data['entry_date'],
                'description'     => $data['description'] ?? null,
                'category'        => $data['category'] ?? null,
                'payment_method'  => $data['payment_method'] ?? null,
                'status'          => $data['status'] ?? 'validee',
                'notes'           => $data['notes'] ?? null,
                'source'          => $data['source'] ?? 'manual',
                'project_id'      => $projectId,
                'payment_stage'   => $data['payment_stage'] ?? null, // acompte|solde (§4A volet 7) — validé en amont
                'journal_line_id' => $mainLine?->id,
            ]);

            return $transaction;
        });
    }

    /**
     * Construit les deux faces de l'écriture selon le type :
     *  revenu       → débit compte / crédit PL-REVENUE
     *  dépense       → débit PL-DEPENSE / crédit compte
     *  virement      → débit compte destination / crédit compte source (neutre pour le résultat)
     *  remboursement→ débit PL-REMBOURSEMENT / crédit compte
     *
     * @return array<int, array{account_code: string, debit?: string, credit?: string, label?: string}>
     */
    private function buildLines(string $type, Account $account, ?Account $accountTo, string $amount): array
    {
        $label = 'Transaction '.ucfirst($type).' '.$amount;

        return match ($type) {
            'revenu' => [
                ['account_code' => $account->account_code, 'debit'  => $amount, 'label' => $label],
                ['account_code' => self::PL_REVENUE,       'credit' => $amount, 'label' => $label],
            ],
            'depense' => [
                ['account_code' => self::PL_EXPENSE,       'debit'  => $amount, 'label' => $label],
                ['account_code' => $account->account_code, 'credit' => $amount, 'label' => $label],
            ],
            'virement' => [
                ['account_code' => $accountTo->account_code, 'debit'  => $amount, 'label' => $label],
                ['account_code' => $account->account_code,   'credit' => $amount, 'label' => $label],
            ],
            'remboursement' => [
                ['account_code' => self::PL_REIMBURSEMENT,  'debit'  => $amount, 'label' => $label],
                ['account_code' => $account->account_code,       'credit' => $amount, 'label' => $label],
            ],
        };
    }

    private function toDecimalString(mixed $raw): string
    {
        if (!is_numeric($raw) || (float) $raw <= 0) {
            throw new InvalidArgumentException('Le montant doit être numérique et strictement positif.');
        }

        return number_format((float) $raw, JournalWriter::SCALE, '.', '');
    }

    /**
     * Modification complète d'une transaction : montant, date, libellé, catégorie, compte,
     * type, notes... L'écriture comptable précédente est PURGÉE puis remplacée par une nouvelle
     * écriture équilibrée — jamais de double comptabilisation (règle 6) ; soldes, revenus/
     * dépenses et statistiques se recalculent donc partout immédiatement.
     *
     * La source d'origine est CONSERVÉE : modifier une transaction importée d'un relevé
     * bancaire ne touche ni au relevé ni aux données d'import (traçabilité §4B).
     *
     * @param  array{type: string, amount: float|string, account_id: string, account_id_to?: string|null, entry_date: string, description?: string|null, category?: string|null, notes?: string|null, project_id?: string|null, payment_stage?: string|null}  $data
     */
    public function update(Household $household, Transaction $transaction, array $data): Transaction
    {
        $type = $data['type'] ?? null;
        if (!in_array($type, Transaction::TYPES, true)) {
            throw new InvalidArgumentException('Type de transaction invalide (revenu|depense|virement|remboursement).');
        }

        $amount = $this->toDecimalString($data['amount'] ?? null);

        // Rattachement projet : le projet doit appartenir AU foyer courant (règle 3).
        $projectId = $data['project_id'] ?? null;
        if ($projectId !== null) {
            $projectExists = \App\Modules\Projects\Models\Project::query()
                ->where('id', $projectId)
                ->where('household_id', $household->id)
                ->exists();
            if (!$projectExists) {
                throw new InvalidArgumentException('Projet introuvable dans ce foyer : rattachement impossible.');
            }
        }

        return DB::transaction(function () use ($household, $transaction, $data, $type, $amount, $projectId) {
            $account = Account::query()
                ->where('id', $data['account_id'])
                ->where('household_id', $household->id)
                ->firstOrFail();

            $accountIdTo = null;
            $accountTo = null;
            if ($type === 'virement') {
                $accountIdTo = $data['account_id_to'] ?? null;
                if (!$accountIdTo || $accountIdTo === $account->id) {
                    throw new InvalidArgumentException('Un virement nécessite un compte de destination différent du compte source.');
                }
                $accountTo = Account::query()
                    ->where('id', $accountIdTo)
                    ->where('household_id', $household->id)
                    ->firstOrFail();
            }

            // 1) Purge de l'écriture précédente (lignes supprimées en cascade via la FK) —
            //    c'est cette purge qui garantit qu'aucun montant n'est comptabilisé deux fois.
            $this->purgeJournal($transaction->journal_line_id, $household);

            // 2) Nouvelle écriture équilibrée ; la source d'origine est préservée.
            $lines = $this->buildLines($type, $account, $accountTo, $amount);
            $journal = $this->writer->write(
                $household,
                $lines,
                $data['entry_date'],
                $data['description'] ?? ('Transaction '.ucfirst($type)),
                $transaction->source,
            );

            $mainLine = collect($journal->lines)->firstWhere('account_code', $account->account_code);

            // 3) Mise à jour de la transaction elle-même.
            $transaction->update([
                'account_id'      => $account->id,
                'account_id_to'   => $type === 'virement' ? $accountIdTo : null,
                'type'            => $type,
                'amount'          => $amount,
                'entry_date'      => $data['entry_date'],
                'description'     => $data['description'] ?? null,
                'category'        => $data['category'] ?? null,
                'notes'           => $data['notes'] ?? null,
                'payment_method'  => $data['payment_method'] ?? $transaction->payment_method,
                'status'          => $data['status'] ?? $transaction->status,
                'project_id'      => $projectId,
                'payment_stage'   => $data['payment_stage'] ?? null,
                'journal_line_id' => $mainLine?->id,
            ]);

            return $transaction->refresh();
        });
    }

    /**
     * Suppression d'une transaction : soft delete (restauration possible — protection contre
     * les erreurs de manipulation) + purge de son écriture comptable, pour que soldes,
     * revenus/dépenses et statistiques se mettent à jour partout sans jamais laisser de
     * trace comptable orpheline ni de montant doublement compté.
     */
    public function remove(Household $household, Transaction $transaction): void
    {
        DB::transaction(function () use ($household, $transaction) {
            $this->purgeJournal($transaction->journal_line_id, $household);
            $transaction->delete(); // SoftDeletes : la ligne reste restaurable via restore().
        });
    }

    /**
     * Restauration d'une transaction supprimée : la ligne est restaurée ET son écriture
     * comptable équilibrée d'origine est recreée (mêmes comptes, type et montant) — les
     * soldes et statistiques retournent donc à leur valeur d'avant suppression.
     */
    public function restoreTransaction(Household $household, Transaction $transaction): Transaction
    {
        if (!$transaction->trashed()) {
            throw new InvalidArgumentException('Cette transaction n’est pas supprimée : rien à restaurer.');
        }

        return DB::transaction(function () use ($household, $transaction) {
            $transaction->restore();

            $account = Account::query()
                ->where('id', $transaction->account_id)
                ->where('household_id', $household->id)
                ->firstOrFail();

            $accountTo = null;
            if ($transaction->type === 'virement' && $transaction->account_id_to) {
                $accountTo = Account::query()
                    ->where('id', $transaction->account_id_to)
                    ->where('household_id', $household->id)
                    ->firstOrFail();
            }

            $lines = $this->buildLines((string) $transaction->type, $account, $accountTo, (string) $transaction->amount);
            $journal = $this->writer->write(
                $household,
                $lines,
                $transaction->entry_date->toDateString(),
                $transaction->description ?? ('Transaction '.ucfirst((string) $transaction->type)),
                $transaction->source,
            );

            $mainLine = collect($journal->lines)->firstWhere('account_code', $account->account_code);
            $transaction->update(['journal_line_id' => $mainLine?->id]);

            return $transaction->refresh();
        });
    }

    /** Purge défensive d'une écriture comptable liée à une transaction (jamais hors foyer). */
    private function purgeJournal(?string $lineId, Household $household): void
    {
        if ($lineId === null) {
            return;
        }

        $line = JournalLine::query()->where('id', $lineId)->first();
        if ($line === null || $line->journal === null) {
            return;
        }

        // Sécurité : ne jamais toucher à une écriture hors du foyer courant (règle 3).
        if ($line->journal->household_id !== $household->id) {
            throw new InvalidArgumentException('Écriture comptable hors du foyer : purge refusée.');
        }

        $line->journal->delete(); // Les lignes sont supprimées en cascade (FK) — soldes recalculés.
    }
}