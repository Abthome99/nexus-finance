<?php

namespace App\Modules\Subscriptions\Services;

use App\Modules\Subscriptions\Models\Subscription;
use App\Modules\Subscriptions\Models\SubscriptionOccurrence;
use App\Modules\Transactions\Models\Transaction;
use App\Modules\Transactions\Services\TransactionService;
use App\Modules\Workspaces\Models\Household;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Abonnements & récurrences (Module 9).
 * - Génération d'échéances IDEMPOTENTE (contrainte UNIQUE subscription_id+due_date :
 *   rejouer la génération ne crée jamais de doublon — leçon apprise du projet).
 * - « Marquer payé » enregistre la dépense via TransactionService (écriture équilibrée),
 *   en rattachant D'ABORD une transaction bancaire existante correspondante si elle existe
 *   → zéro double comptabilisation par construction.
 * - Échéances passées non payées → statut 'overdue' (visibles, jamais oubliées).
 */
class SubscriptionService
{
    public const HORIZON_MONTHS = 12; // génère 12 échéances à l'avance

    public function __construct(private readonly TransactionService $transactions) {}

    /** Créer une souscription + générer immédiatement ses échéances (y compris écoulées). */
    public function create(Household $household, array $data): Subscription
    {
        if (!in_array($data['frequency'] ?? 'monthly', Subscription::FREQUENCIES, true)) {
            throw new InvalidArgumentException('Fréquence invalide (monthly|yearly|weekly).');
        }

        return DB::transaction(function () use ($household, $data) {
            $subscription = Subscription::create([
                'household_id' => $household->id,
                'name'         => $data['name'],
                'amount'       => $data['amount'],
                'frequency'    => $data['frequency'] ?? 'monthly',
                'first_charge' => $data['first_charge'],
                'due_day'      => $data['due_day'] ?? null,
                'account_id'   => $data['account_id'] ?? null,
                'category'     => $data['category'] ?? null,
                'status'       => 'active',
            ]);

            $this->generateOccurrences($subscription);

            return $subscription;
        });
    }

    /**
     * Génère les échéances futures sur l'horizon + marque les écoulées impayées en overdue.
     * Idempotent : la contrainte UNIQUE rend tout re-run sans effet.
     */
    public function generateOccurrences(Subscription $subscription): int
    {
        $first = Carbon::parse($subscription->first_charge);
        $today = Carbon::today();
        $horizonEnd = $today->copy()->addMonths(self::HORIZON_MONTHS);

        $created = 0;
        $cursor = $first->copy();
        $frequency = $subscription->frequency;

        // Échéances écoulées (rattrapage immédiat — leçon du projet : dates passées ignorées autrefois).
        while ($cursor->copy()->lte($today)) {
            $created += $this->upsertOccurrence($subscription, $cursor->toDateString());
            $cursor = $this->nextDate($cursor, $frequency);
            if ($cursor->gt($today)) {
                break;
            }
        }

        // Échéances à venir sur l'horizon.
        while ($cursor->copy()->lte($horizonEnd)) {
            $created += $this->upsertOccurrence($subscription, $cursor->toDateString());
            $cursor = $this->nextDate($cursor, $frequency);
        }

        // Marquage overdue des échéances passées non payées.
        SubscriptionOccurrence::where('subscription_id', $subscription->id)
            ->where('due_date', '<', $today->toDateString())
            ->where('status', 'planned')
            ->update(['status' => 'overdue']);

        return $created;
    }

    private function upsertOccurrence(Subscription $subscription, string $dueDate): int
    {
        $exists = SubscriptionOccurrence::where('subscription_id', $subscription->id)
            ->where('due_date', $dueDate)
            ->exists();

        if ($exists) {
            return 0; // idempotence : jamais de doublon
        }

        SubscriptionOccurrence::create([
            'subscription_id' => $subscription->id,
            'due_date'        => $dueDate,
            'amount'          => $subscription->amount,
            'status'          => 'planned',
        ]);

        return 1;
    }

    private function nextDate(Carbon $cursor, string $frequency): Carbon
    {
        return match ($frequency) {
            'yearly'  => $cursor->addYear(),
            'weekly'  => $cursor->addWeek(),
            default   => $cursor->addMonth(), // monthly
        };
    }

    /** Marquer une échéance payée : rattache une transaction existante ou en crée une (dépend du compte). */
    public function markPaid(SubscriptionOccurrence $occurrence, ?string $accountId = null): Transaction
    {
        if ($occurrence->status === 'paid') {
            throw new InvalidArgumentException('Échéance déjà payée — aucun double paiement possible.');
        }

        return DB::transaction(function () use ($occurrence, $accountId) {
            $subscription = $occurrence->subscription;

            // 1) Rattachement d'abord : une transaction du foyer correspondante existe déjà ?
            $existing = Transaction::where('household_id', $subscription->household_id)
                ->where('type', 'depense')
                ->where('amount', $subscription->amount)
                ->whereDate('entry_date', $occurrence->due_date)
                ->first();

            if ($existing !== null) {
                $occurrence->update(['status' => 'paid', 'transaction_id' => $existing->id]);

                return $existing;
            }

            // 2) Sinon : création de la dépense (écriture équilibrée via TransactionService).
            $accountModel = \App\Modules\Accounts\Models\Account::class;
            if ($accountId !== null) {
                $account = $accountModel::where('id', $accountId)->firstOrFail();
            } elseif ($subscription->account_id !== null) {
                $account = $accountModel::where('id', $subscription->account_id)->firstOrFail();
            } else {
                $account = null;
            }

            if ($account === null) {
                throw new InvalidArgumentException('Aucun compte disponible pour journaliser ce paiement.');
            }

            $transaction = $this->transactions->create($subscription->household, [
                'type'        => 'depense',
                'amount'      => $subscription->amount,
                'account_id'  => $account->id,
                'entry_date'  => $occurrence->due_date->toDateString(),
                'description' => 'Abonnement '.$subscription->name,
                'category'    => $subscription->category,
                'source'      => 'mark_paid',
            ]);

            $occurrence->update(['status' => 'paid', 'transaction_id' => $transaction->id]);

            return $transaction;
        });
    }
}