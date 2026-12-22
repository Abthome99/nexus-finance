<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Category;
use App\Models\RecurringOccurrence;
use App\Models\RecurringPriceHistory;
use App\Models\Household;
use App\Models\Transaction;
use App\Models\Merchant;
use App\Models\PaymentLog;
use App\Models\Subscription;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class SubscriptionController extends Controller
{
    private const FREQUENCIES = ['daily', 'weekly', 'bi_weekly', 'monthly', 'bi_monthly',
        'quarterly', 'semi_annual', 'yearly', 'biennial', 'custom'];

    /** Statuts acceptés par l'API (contrainte SQL alignée — migration 0016). */
    private const ALL_STATUSES = ['active', 'trial', 'paused', 'suspended', 'cancelled', 'terminated', 'expired', 'archived'];

    /**
     * Champs partagés de validation create/update (spec « Gestion des charges fixes »).
     * Règles sous forme de tokens séparés (robuste toutes versions Laravel :
     * pas de concaténation de chaînes contenant '|').
     */
    private function chargeRules(bool $create): array
    {
        $base = $create ? ['required'] : ['sometimes', 'required'];

        return [
            'name' => [...$base, 'string', 'max:120'],
            'frequency' => [...$base, 'in:' . implode(',', self::FREQUENCIES)],
            'amount' => [...$base, 'numeric', 'min:0.01', 'max:99999999'],
            'currency' => ['nullable', 'string', 'size:3'],
            'first_charge' => 'nullable|date',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'next_due_date' => 'nullable|date',
            'status' => ['nullable', 'in:' . implode(',', self::ALL_STATUSES)],
            'payment_method' => ['nullable', 'in:' . implode(',', array_keys(Subscription::PAYMENT_METHODS))],
            'contract_reference' => 'nullable|string|max:80',
            'client_number' => 'nullable|string|max:80',
            'subscribed_at' => 'nullable|date',
            'trial_end_date' => 'nullable|date',
            'renewal_conditions' => 'nullable|string|max:1000',
            'custom_interval' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'custom_unit' => ['nullable', 'in:days,months,years'],
            'category_id' => 'nullable|uuid',
            'account_id' => 'nullable|uuid',
            'merchant_id' => 'nullable|integer',
            'kind' => ['nullable', 'in:' . Subscription::KIND_CHARGE . ',' . Subscription::KIND_SUBSCRIPTION],
            'notes' => 'nullable|string|max:1000',
        ];
    }

    private function resolveHousehold(Request $request): Household
    {
        $hid = $request->input('household_id') ?? $request->header('X-Household-Id');
        abort_unless($hid, 422, 'household_id manquant.');
        abort_unless(
            Auth::user()->memberships()->where('household_id', $hid)->exists(),
            403, 'Accès refusé à ce foyer.'
        );
        return Household::findOrFail($hid);
    }

    /** Liste des charges + agrégats normalisés (€/mois) pour le strip de stats. */
    public function index(Request $request)
    {
        $household = $this->resolveHousehold($request);

        $query = Subscription::where('household_id', $household->id)
            ->with(['category:id,name,icon,color', 'account:id,name', 'merchant:id,name'])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('frequency'), fn ($q) => $q->where('frequency', $request->string('frequency')))
            ->when($request->filled('kind'), fn ($q) => $q->whereIn('kind', explode(',', (string) $request->query('kind'))))
            ->orderByRaw("next_due_date IS NULL ASC")
            ->orderBy('next_due_date')
            ->orderBy('name');

        $items = $query->get()->map(function (Subscription $s) {
            return [
                'id' => $s->id,
                'name' => $s->name,
                'kind' => $s->kind ?? Subscription::KIND_SUBSCRIPTION,
                'merchant_name' => $s->merchant?->name,
                'merchant_id' => $s->merchant_id,
                'frequency' => $s->frequency,
                'amount' => (float) $s->amount,
                'monthly_equivalent' => $s->monthlyEquivalent(),
                'next_due_date' => $s->next_due_date?->format('Y-m-d'),
                'days_until_due' => $s->daysUntilDue(),
                'status' => $s->status,
                'last_paid_at' => $s->last_paid_at?->format('Y-m-d'),
                'notes' => $s->notes,
                'category' => $s->category ? ['id' => $s->category->id, 'name' => $s->category->name, 'icon' => $s->category->icon, 'color' => $s->category->color] : null,
                'account' => $s->account ? ['id' => $s->account->id, 'name' => $s->account->name] : null,
            ];
        });

        // Agrégats sur les éléments actifs uniquement.
        $active = $items->where('status', Subscription::STATUS_ACTIVE);
        return response()->json([
            'data' => $items,
            'summary' => [
                'monthly_total' => round($active->sum('monthly_equivalent'), 2),
                'annualized_total' => round($active->sum('monthly_equivalent') * 12, 2),
                'active_count' => $active->count(),
                'due_within_30_days' => $active->whereBetween('days_until_due', [0, 30])->count(),
                'overdue' => $active->where('days_until_due', '<', 0)->count(),
            ],
        ]);
    }

    public function store(Request $request)
    {
        $household = $this->resolveHousehold($request);

        $data = $request->validate($this->chargeRules(true));

        // Devise par défaut EUR si non fournie (colonne NOT NULL DEFAULT).
        $data['currency'] = strtoupper((string) ($data['currency'] ?? 'EUR')) ?: 'EUR';

        // Références croisées doivent appartenir au foyer (pas d'injection de données).
        foreach (['category_id', 'account_id', 'merchant_id'] as $key) {
            if (! empty($data[$key])) {
                $model = match ($key) {
                    'category_id' => Category::class,
                    'merchant_id' => Merchant::class,
                    default => Account::class,
                };
                abort_unless(
                    $model::where('id', $data[$key])->where('household_id', $household->id)->exists(),
                    403, "La référence {$key} n'appartient pas à ce foyer."
                );
            }
        }

        $first = $data['first_charge'] ?? now()->format('Y-m-d');
        // Prochaine échéance = premier prélèvement (ou la date choisie par l'utilisateur).
        $nextDue = $data['first_charge'] ?? null;

        $sub = Subscription::create($data + [
            'household_id' => $household->id,
            'first_charge' => $first,
            'next_due_date' => $data['first_charge']
                ?? (new Subscription(['frequency' => $data['frequency']]))->advanceNextDue(),
            'status' => $data['status'] ?? Subscription::STATUS_ACTIVE,
        ]);

        // Création avec une date ANTÉRIEURE : générer immédiatement les échéances écoulées
        // (idempotent via UNIQUE subscription_id+due_date) pour qu'elles apparaissent en retard.
        try {
            app(\App\Services\RecurringScheduler::class)->generateForHousehold($household);
        } catch (\Throwable $e) {
            // La création ne doit jamais échouer à cause de la génération d'échéances.
        }

        return response()->json($sub, 201);
    }

    public function update(Request $request, Subscription $subscription)
    {
        $household = $this->resolveHousehold($request);
        abort_unless($subscription->household_id === $household->id, 403);

        $data = $request->validate($this->chargeRules(false));

        foreach (['category_id', 'account_id', 'merchant_id'] as $key) {
            if (! empty($data[$key])) {
                $model = match ($key) {
                    'category_id' => Category::class,
                    'merchant_id' => Merchant::class,
                    default => Account::class,
                };
                abort_unless(
                    $model::where('id', $data[$key])->where('household_id', $household->id)->exists(),
                    403, "La référence {$key} n'appartient pas à ce foyer."
                );
            }
        }

        // Cohérence store/update : quand un premier prélèvement est fourni, next_due_date
        // (la date réellement utilisée par le calendrier, le dashboard et les alertes)
        // doit suivre la modification — sinon la date affichée reste l'ancienne et
        // l'utilisateur a l'impression que « la modification n'est pas enregistrée ».
        if (! empty($data['first_charge'])) {
            $data['next_due_date'] = $data['first_charge'];
        }

        // Historique des tarifs : si le montant change, on conserve l'ancienne valeur
        // (détection « augmentation de prix », spec §10/§13 — jamais d'écrasement).
        $priceChanged = false;
        if (isset($data['amount']) && bccomp((string) $data['amount'], (string) $subscription->amount, 2) !== 0) {
            RecurringPriceHistory::create([
                'household_id' => $household->id,
                'subscription_id' => $subscription->id,
                'effective_from' => now()->format('Y-m-d'),
                'old_amount' => (string) $subscription->amount,
                'new_amount' => (string) $data['amount'],
            ]);
            $priceChanged = true;
        }

        $subscription->update($data);

        // Prise en compte des dates ANTÉRIEURES : on régénère les échéances du foyer de
        // façon idempotente (contrainte UNIQUE subscription_id+due_date) pour que les
        // mensualités écoulées depuis une date passée apparaissent immédiatement en retard,
        // au lieu d'attendre le prochain passage du planificateur.
        try {
            (app(\App\Services\RecurringScheduler::class))->generateForHousehold($subscription->household);
        } catch (\Throwable $e) {
            // Ne jamais faire échouer la sauvegarde à cause de la génération d'échéances.
        }

        return response()->json(array_merge($subscription->fresh()->toArray(), [
            'price_changed' => $priceChanged,
        ]));
    }

    /**
     * Détecte une transaction comptable existante correspondant à l'échéance :
     * même foyer, dépense/postée, sans échéance rattachée, montant ±2 %,
     * date ±7 jours. Sert à RATTACHER plutôt que recréer (anti-doublon).
     */
    private function findMatchingTransaction(Household $household, RecurringOccurrence $occurrence): ?Transaction
    {
        $due = $occurrence->due_date?->copy()->startOfDay() ?? now()->subWeek();

        return Transaction::where('household_id', $household->id)
            ->where('status', 'posted')
            ->whereIn('type', ['expense', 'refund'])
            ->whereNull('occurrence_id')
            ->whereBetween('date', [
                $due->copy()->subDays(7)->format('Y-m-d'),
                $due->copy()->addDays(7)->format('Y-m-d'),
            ])
            ->whereBetween('amount', [
                round((float) $occurrence->amount * 0.98, 2),
                round((float) $occurrence->amount * 1.02, 2),
            ])
            ->orderByDesc('date')
            ->first();
    }

    /**
     * Enregistre le paiement d'une échéance récurrente (Phase B).
     * Flux : détection de transaction existante → sinon écriture comptable partie double
     * via TransactionService (atomique) → liaison occurrence↔transaction garantie par la
     * contrainte UNIQUE SQL → historique + avance du cycle + régénération des échéances.
     * « Payé » deux fois = refus 409 systématique.
     */
    public function payOccurrence(Request $request, RecurringOccurrence $occurrence)
    {
        $household = $this->resolveHousehold($request);
        abort_unless($occurrence->household_id === $household->id, 403);

        $subscription = $occurrence->subscription;
        abort_unless($subscription && $subscription->household_id === $household->id, 404);

        $data = $request->validate([
            'account_id' => ['nullable', 'uuid'],
            'description' => ['nullable', 'string', 'max:255'],
            'paid_on' => ['nullable', 'date'],
        ]);

        if ($occurrence->status === RecurringOccurrence::STATUS_PAID) {
            abort(409, 'Échéance déjà payée — consulte l\'historique des paiements pour éviter tout doublon.');
        }

        $accountId = $data['account_id'] ?? null;
        if ($accountId) {
            abort_unless(
                Account::where('id', $accountId)->where('household_id', $household->id)->exists(),
                403, 'Compte hors foyer.'
            );
        }

        $paidOn = $data['paid_on'] ?? now()->format('Y-m-d');
        $amount = (float) $occurrence->amount;
        $description = $data['description'] ?? sprintf('Paiement — %s', $subscription->name);

        $outcome = DB::transaction(function () use ($household, $occurrence, $subscription, $accountId, $paidOn, $amount, $description) {
            $linkedExisting = false;
            $match = $this->findMatchingTransaction($household, $occurrence);

            if ($match) {
                // Transaction déjà présente : on la rattache (jamais de double écriture).
                $match->update(['occurrence_id' => $occurrence->id]);
                $transactionId = $match->id;
                $linkedExisting = true;
            } elseif ($accountId) {
                // Écriture comptable atomique via le service existant.
                $journal = app(\App\Services\TransactionService::class)->record($household, [
                    'type' => 'expense',
                    'date' => $paidOn,
                    'amount' => $amount,
                    'description' => $description,
                    'account_from_id' => $accountId,
                ]);

                $firstLineId = \App\Models\JournalLine::where('journal_id', $journal->id)->orderBy('id')->value('id');

                $transaction = $household->transactions()->create([
                    'date' => $paidOn,
                    'type' => 'expense',
                    'amount' => $amount,
                    'description' => $description,
                    'account_id_from' => $accountId,
                    'journal_line_id' => $firstLineId,
                    'status' => 'posted',
                    'source' => 'subscription_occurrence',
                    'occurrence_id' => $occurrence->id,
                    'created_by' => Auth::id(),
                ]);
                $transactionId = $transaction->id;
            } else {
                // Paiement hors compte explicite : on retombe sur le compte de la charge
                // puis le premier compte du foyer — la dépense est ainsi journalisée et
                // déduite du solde total. À défaut (aucun compte), elle reste enregistrée
                // rattachée à l'occurrence (visible au solde via les opérations non rattachées).
                $fallback = $subscription->account_id ?? \App\Models\Account::where('household_id', $household->id)->orderBy('id')->value('id');
                $transactionId = $this->recordExpenseTransaction($household, $paidOn, $amount, $description, $fallback, (int) $occurrence->id, 'subscription_occurrence');
            }

            $log = PaymentLog::create([
                'subscription_id' => $subscription->id,
                'household_id' => $household->id,
                'paid_at' => $paidOn,
                'amount' => $amount,
                'account_id' => $accountId ?? $subscription->account_id,
                'note' => $description,
            ]);

            $occurrence->update([
                'status' => RecurringOccurrence::STATUS_PAID,
                'payment_log_id' => $log->id,
            ]);

            // Avance du cycle depuis la date réellement payée.
            $subscription->update([
                'next_due_date' => (new Subscription($subscription->getAttributes()))
                    ->advanceNextDue($occurrence->due_date?->format('Y-m-d')),
                'last_paid_at' => $paidOn,
            ]);

            return ['log_id' => $log->id, 'transaction_id' => $transactionId, 'linked_existing' => $linkedExisting];
        });

        // Régénération des échéances manquantes après avance du cycle (non bloquant).
        try {
            app(\App\Services\RecurringScheduler::class)->generateForHousehold($household);
        } catch (\Throwable) { /* best effort */ }

        return response()->json([
            'occurrence' => $occurrence->fresh(),
            'payment_log_id' => $outcome['log_id'],
            'transaction_id' => $outcome['transaction_id'],
            'linked_existing_transaction' => $outcome['linked_existing'],
        ], 201);
    }

    /**
     * Échéances récurrentes générées (Phase A) : liste filtrable, tri chronologique.
     * Filtres : status, horizon en jours avant échéance (days_ahead), limite n.
     */
    public function occurrences(Request $request)
    {
        $household = $this->resolveHousehold($request);

        $query = RecurringOccurrence::where('household_id', $household->id)
            ->with([
                'subscription:id,name,kind,frequency,currency,status',
                'subscription.category:id,name,color',
                'subscription.account:id,name',
                'subscription.merchant:id,name',
            ])
            ->orderBy('due_date');

        if ($status = $request->input('status')) {
            abort_unless(in_array($status, RecurringOccurrence::ALL_STATUSES, true), 422, 'Statut inconnu.');
            $query->where('status', $status);
        }
        if (($days = (int) $request->input('days_ahead')) > 0) {
            $until = now()->addDays(min($days, 3650))->format('Y-m-d');
            $query->whereDate('due_date', '<=', $until);
        }
        if (($limit = (int) $request->input('limit')) > 0) {
            $query->limit(min($limit, 500));
        }

        $rows = $query->get();

        // Traces de rapprochement : UNE seule requête pour toutes les échéances renvoyées.
        $reconByOcc = \Illuminate\Support\Facades\DB::table('reconciliation_logs')
            ->whereIn('occurrence_id', $rows->pluck('id'))
            ->orderByDesc('id')
            ->get()
            ->groupBy('occurrence_id');

        return response()->json($rows->map(function (RecurringOccurrence $o) use ($reconByOcc) {
            $a = $o->toArray();
            $a['effective_status'] = $o->effectiveStatus();
            $a['status_label'] = RecurringOccurrence::statusLabels()[$o->effectiveStatus()] ?? $o->effectiveStatus();
            $log = $reconByOcc->get($o->id)?->first();
            $a['reconciliation'] = $log ? [
                'log_id' => (int) $log->id,
                'level' => (string) $log->level,
                'status' => (string) $log->status,
                'score' => (float) $log->score,
            ] : null;
            return $a;
        }));
    }

    /**
     * Change le statut d'une échéance (Prévu / En attente / Annulé / Contesté).
     * « Payé » reste réservé au flux de paiement comptabilisé (Phase B) afin de ne jamais
     * prétendre un prélèvement sans transaction — règle spec §8/§16.
     */
    public function setOccurrenceStatus(Request $request, RecurringOccurrence $occurrence)
    {
        $household = $this->resolveHousehold($request);
        abort_unless($occurrence->household_id === $household->id, 403);

        $data = $request->validate([
            'status' => ['required', 'in:planned,pending,cancelled,disputed'],
        ]);

        $occurrence->update($data);

        return response()->json([
            'occurrence' => $occurrence->fresh(),
            'status_label' => RecurringOccurrence::statusLabels()[(string) $occurrence->status],
        ]);
    }

    /** Suppression — refusée si des transactions y sont rattachées ? Pas de FK : suppression simple avec confirmation côté UI. */
    public function destroy(Request $request, Subscription $subscription)
    {
        $household = $this->resolveHousehold($request);
        abort_unless($subscription->household_id === $household->id, 403);
        $subscription->delete();
        return response()->noContent();
    }

    /**
     * Marquer une charge comme payée aujourd'hui :
     * - next_due_date avance d'un cycle complet (logique de fréquence côté modèle)
     * - last_paid_at = aujourd'hui, statut repassé actif si pause.
     */
    public function markPaid(Request $request, Subscription $subscription)
    {
        $household = $this->resolveHousehold($request);
        abort_unless($subscription->household_id === $household->id, 403);

        // Atomicité : journalisation du paiement ET advancement du cycle ensemble.
        $result = DB::transaction(function () use ($request, $household, $subscription) {
            $prevDue = $subscription->next_due_date?->format('Y-m-d');
            $next = $subscription->advanceNextDue();

            $log = PaymentLog::create([
                'subscription_id' => $subscription->id,
                'household_id' => $subscription->household_id,
                'paid_at' => now()->format('Y-m-d'),
                'amount' => (float) $subscription->amount,
                'account_id' => $subscription->account_id,
                'note' => $request->input('note'),
            ]);

            // Synchronisation de l'échéance récurrente générée correspondante :
            // on ne laisse jamais une échéance « prévue » survivre à un paiement.
            if ($prevDue !== null) {
                $occ = RecurringOccurrence::where('subscription_id', $subscription->id)
                    ->whereDate('due_date', $prevDue)
                    ->whereIn('status', [RecurringOccurrence::STATUS_PLANNED, RecurringOccurrence::STATUS_OVERDUE])
                    ->first();
                if ($occ) {
                    $occ->update([
                        'status' => RecurringOccurrence::STATUS_PAID,
                        'payment_log_id' => $log->id,
                    ]);

                    // Anti-double comptabilisation : on rattache d'abord une transaction
                    // bancaire existante correspondante ; sinon on enregistre la dépense
                    // (journalisée sur un compte de secours si disponible) pour qu'elle
                    // apparaisse aux dépenses du mois ET soit déduite du solde total.
                    $match = $this->findMatchingTransaction($household, $occ);
                    if ($match) {
                        $match->update(['occurrence_id' => $occ->id]);
                    } else {
                        $fallback = $subscription->account_id ?? \App\Models\Account::where('household_id', $household->id)->orderBy('id')->value('id');
                        $this->recordExpenseTransaction($household, now()->format('Y-m-d'), (float) ($occ->amount ?? $subscription->amount), $request->input('note') ?: sprintf('Paiement — %s', $subscription->name), $fallback, (int) $occ->id, 'mark_paid');
                    }
                }
            }

            $subscription->update([
                'next_due_date' => $next,
                'last_paid_at' => now()->format('Y-m-d'),
                'status' => Subscription::STATUS_ACTIVE,
            ]);

            return $log;
        });

        return response()->json(array_merge(
            $subscription->fresh()->toArray(),
            ['payment_log_id' => $result->id]
        ));
    }

    /**
     * Enregistre une dépense avec écriture comptable si un compte est disponible
     * (journal + transaction liés), sinon en standalone rattaché à l'occurrence.
     * Utilisé par payOccurrence ET markPaid — source unique de vérité.
     */
    private function recordExpenseTransaction(\App\Models\Household $household, string $paidOn, float $amount, string $description, ?string $accountId, int $occurrenceId, string $source): int
    {
        if ($accountId !== null) {
            $journal = app(\App\Services\TransactionService::class)->record($household, [
                'type' => 'expense',
                'date' => $paidOn,
                'amount' => $amount,
                'description' => $description,
                'account_from_id' => $accountId,
            ]);
            $firstLineId = \App\Models\JournalLine::where('journal_id', $journal->id)->orderBy('id')->value('id');
        } else {
            $firstLineId = null;
        }

        $tx = $household->transactions()->create([
            'date' => $paidOn,
            'type' => 'expense',
            'amount' => $amount,
            'description' => $description,
            'account_id_from' => $accountId,
            'journal_line_id' => $firstLineId,
            'status' => 'posted',
            'source' => $source,
            'occurrence_id' => $occurrenceId,
            'created_by' => Auth::id(),
        ]);

        return (int) $tx->id;
    }

    /** Détail d'une charge/abonnement : relations chargées + contrôle d'appartenance au foyer. */
    public function show(Request $request, Subscription $subscription)
    {
        $household = $this->resolveHousehold($request);
        abort_unless($subscription->household_id === $household->id, 403, 'Accès refusé à cette charge.');

        return response()->json($subscription->load(['category', 'account', 'merchant']));
    }

    /**
     * Changement de statut (suspendre / résilier / archiver / terminer / réactiver).
     * Journalisé implicitement via updated_at ; aucune écriture comptable ici
     * (les paiements restent gérés par markPaid / payment_logs).
     */
    public function setStatus(Request $request, Subscription $subscription)
    {
        $household = $this->resolveHousehold($request);
        abort_unless($subscription->household_id === $household->id, 403);

        $data = $request->validate(['status' => ['required', 'in:' . implode(',', self::ALL_STATUSES)]]);
        $new = (string) $data['status'];

        // Cohérence métier : une charge résiliée/terminée ne peut plus être « active ».
        if ($subscription->status === Subscription::STATUS_TERMINATED && $new !== Subscription::STATUS_TERMINATED) {
            abort(422, 'Une charge terminée ne peut plus changer de statut.');
        }

        $subscription->update($data + (in_array($new, [Subscription::STATUS_CANCELLED, Subscription::STATUS_TERMINATED], true)
            ? ['end_date' => now()->format('Y-m-d')] // résiliation/fin → date du jour par défaut
            : []));

        return response()->json(['subscription' => $subscription->fresh(), 'status' => $new]);
    }

    /**
     * Pièce justificative — upload (PDF/image/doc, max 5 Mo).
     * Stockée hors racine web dans storage/app/public/subscription_documents ;
     * seule l'API authentifiée la délivre (pas d'exposition publique).
     */
    public function uploadDocument(Request $request, Subscription $subscription)
    {
        $household = $this->resolveHousehold($request);
        abort_unless($subscription->household_id === $household->id, 403);

        $request->validate([
            'document' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp,doc,docx', 'max:5120'],
        ]);

        $file = $request->file('document');
        $storedName = bin2hex(random_bytes(8)) . '.' . strtolower($file->getClientOriginalExtension());
        $target = storage_path('app/public/subscription_documents/' . $storedName);

        if (! is_dir(dirname($target))) {
            mkdir(dirname($target), 0755, true);
        }
        $file->move(dirname($target), $storedName);

        // Remplace l'ancienne pièce si présente.
        if ($subscription->document_filename && file_exists(storage_path('app/public/subscription_documents/' . $subscription->document_filename))) {
            @unlink(storage_path('app/public/subscription_documents/' . $subscription->document_filename));
        }

        $subscription->update([
            'document_filename' => $storedName,
            'document_original' => $file->getClientOriginalName(),
        ]);

        return response()->json(['ok' => true, 'original' => $file->getClientOriginalName()], 201);
    }

    /** Téléchargement de la pièce justificative (stream sécurisé, nom d'origine). */
    public function getDocument(Request $request, Subscription $subscription)
    {
        $household = $this->resolveHousehold($request);
        abort_unless($subscription->household_id === $household->id, 403);

        if (! $subscription->document_filename) {
            abort(404, 'Aucune pièce justificative.');
        }

        $path = storage_path('app/public/subscription_documents/' . $subscription->document_filename);
        abort_unless(file_exists($path), 404, 'Fichier introuvable sur le serveur.');

        return response()->download($path, (string) ($subscription->document_original ?: $subscription->document_filename));
    }

    /**
     * Agrégats du module 9 : totaux par type, prochaines échéances,
     * top fournisseurs, paiements mensuels (6 derniers mois).
     */
    public function analytics(Request $request)
    {
        $household = $this->resolveHousehold($request);
        $horizon = max(1, min((int) $request->input('horizon', 30), 365));

        $subs = Subscription::where('household_id', $household->id)->get();
        $active = $subs->where('status', Subscription::STATUS_ACTIVE);

        // Coûts normalisés par type (charges fixes / abonnements).
        $byKind = [];
        foreach ([Subscription::KIND_CHARGE, Subscription::KIND_SUBSCRIPTION] as $k) {
            $rows = $active->where('kind', $k);
            $byKind[$k] = [
                'count' => $rows->count(),
                'monthly_equivalent' => round($rows->sum(fn ($s) => $s->monthlyEquivalent()), 2),
            ];
        }
        $monthlyTotal = round($active->sum(fn ($s) => $s->monthlyEquivalent()), 2);

        // Prochaines échéances dans l'horizon (retards inclus, tri par urgence).
        $upcoming = [];
        foreach ($active as $s) {
            $d = $s->daysUntilDue();
            if ($d <= $horizon) {
                $upcoming[] = [
                    'id' => $s->id, 'name' => $s->name, 'kind' => $s->kind,
                    'amount' => (float) $s->amount, 'next_due_date' => $s->next_due_date?->format('Y-m-d'),
                    'days_until_due' => $d, 'overdue' => $d < 0,
                ];
            }
        }
        usort($upcoming, fn ($a, $b) => $a['days_until_due'] <=> $b['days_until_due']);

        // Top fournisseurs (nom du marchand, sinon nom de la charge).
        $providers = [];
        foreach ($subs as $s) {
            $label = $s->merchant?->name ?? $s->name;
            if (! isset($providers[$label])) {
                $providers[$label] = ['name' => $label, 'count' => 0, 'monthly_equivalent' => 0.0];
            }
            $providers[$label]['count']++;
            if ($s->status === Subscription::STATUS_ACTIVE) {
                $providers[$label]['monthly_equivalent'] += $s->monthlyEquivalent();
            }
        }
        usort($providers, fn ($a, $b) => $b['monthly_equivalent'] <=> $a['monthly_equivalent']);

        // Paiements agrégés par mois (6 derniers mois, depuis payment_logs).
        $logs = PaymentLog::where('household_id', $household->id)
            ->where('paid_at', '>=', now()->subMonths(5)->startOfMonth())
            ->get(['paid_at', 'amount']);
        $byMonth = [];
        for ($i = 5; $i >= 0; $i--) {
            $key = now()->subMonths($i)->format('Y-m');
            $rows = $logs->filter(fn ($l) => $l->paid_at?->format('Y-m') === $key);
            $byMonth[] = [
                'month' => $key,
                'total' => round((float) $rows->sum('amount'), 2),
                'count' => $rows->count(),
            ];
        }

        return response()->json([
            'monthly_total' => $monthlyTotal,
            'annualized_total' => round($monthlyTotal * 12, 2),
            'active_count' => $active->count(),
            'by_kind' => $byKind,
            'upcoming' => array_slice($upcoming, 0, 15),
            'overdue_count' => count(array_filter($upcoming, fn ($u) => $u['overdue'])),
            'top_providers' => array_slice($providers, 0, 8),
            'payments_by_month' => $byMonth,
        ]);
    }

    /** Historique paginé des paiements + synthèse (total global, ce mois-ci). */
    public function paymentHistory(Request $request)
    {
        $household = $this->resolveHousehold($request);
        $limit = min(200, max(1, (int) $request->input('per_page', 50)));

        $paginated = PaymentLog::where('household_id', $household->id)
            ->with(['subscription:id,name,kind', 'account:id,name'])
            ->latest('paid_at')->latest('id')
            ->paginate($limit, ['*'], 'page', max(1, (int) $request->input('page', 1)));

        $items = collect($paginated->items())->map(fn ($l) => [
            'id' => $l->id,
            'subscription_id' => $l->subscription_id,
            'subscription_name' => $l->subscription?->name,
            'kind' => $l->subscription?->kind,
            'paid_at' => $l->paid_at?->format('Y-m-d'),
            'amount' => (float) $l->amount,
            'account_name' => $l->account?->name,
            'note' => $l->note,
        ]);

        // Synthèses calculées sur l'intégralité de l'historique du foyer.
        $all = PaymentLog::where('household_id', $household->id)->get(['amount', 'paid_at']);
        $thisMonth = $all->filter(fn ($l) => $l->paid_at?->format('Y-m') === now()->format('Y-m'));

        return response()->json([
            'data' => $items,
            'total' => $paginated->total(),
            'last_page' => $paginated->lastPage(),
            'current_page' => $paginated->currentPage(),
            'summary' => [
                'count' => $all->count(),
                'all_time_total' => round((float) $all->sum('amount'), 2),
                'this_month_total' => round((float) $thisMonth->sum('amount'), 2),
            ],
        ]);
    }

    /**
     * Synthèse pour le tableau de bord et l'assistant IA :
     * coût mensuel équivalent des charges actives + annualisé.
     */
    public function summary(Request $request)
    {
        $household = $this->resolveHousehold($request);

        $actives = Subscription::where('household_id', $household->id)
            ->where('status', Subscription::STATUS_ACTIVE)
            ->get();

        $monthly = 0.0;
        foreach ($actives as $s) {
            $monthly += $s->monthlyEquivalent();
        }

        return response()->json([
            'active_count' => $actives->count(),
            'monthly_total' => round($monthly, 2),
            'annualized_total' => round($monthly * 12, 2),
        ]);
    }

    /**
     * Dashboard « Charges fixes & abonnements » — un seul appel :
     * KPIs d'ensemble, prochaines échéances, ajouts récents et données
     * pré-formatées pour les graphiques (répartitions, catégories,
     * évolution mensuelle, comparaison entre mois, coût annuel par fournisseur).
     */
    public function dashboard(Request $request)
    {
        $household = $this->resolveHousehold($request);
        $alertDays = max(1, min((int) $request->input('alert_days', 7), 90));

        $subs = Subscription::with(['merchant', 'category'])
            ->where('household_id', $household->id)
            ->get();
        $active = $subs->where('status', Subscription::STATUS_ACTIVE);

        $chargesActive = $active->where('kind', Subscription::KIND_CHARGE);
        $subsActive = $active->where('kind', Subscription::KIND_SUBSCRIPTION);

        $monthlyCharges = round((float) $chargesActive->sum(fn ($s) => $s->monthlyEquivalent()), 2);
        $monthlySubs = round((float) $subsActive->sum(fn ($s) => $s->monthlyEquivalent()), 2);
        $recurringTotal = round($monthlyCharges + $monthlySubs, 2);

        // --- Retards & échéances selon le seuil d'alerte ---
        $overdue = $active->filter(fn ($s) => $s->daysUntilDue() < 0);
        $dueSoon = $active->filter(fn ($s) => $s->daysUntilDue() >= 0 && $s->daysUntilDue() <= $alertDays);

        // --- Prochains prélèvements (horizon 60 jours, retards compris) ---
        $upcoming = [];
        foreach ($active as $s) {
            $d = $s->daysUntilDue();
            if ($d <= 60) {
                $upcoming[] = [
                    'id' => $s->id,
                    'name' => $s->name,
                    'kind' => $s->kind,
                    'amount' => (float) $s->amount,
                    'monthly_equivalent' => $s->monthlyEquivalent(),
                    'next_due_date' => $s->next_due_date?->format('Y-m-d'),
                    'days_until_due' => $d,
                    'overdue' => $d < 0,
                ];
            }
        }
        usort($upcoming, fn ($a, $b) => $a['days_until_due'] <=> $b['days_until_due']);

        // --- Abonnements / charges récemment ajoutés (90 derniers jours) ---
        $recent = $subs
            ->filter(fn ($s) => $s->created_at?->gte(now()->subDays(90)))
            ->sortByDesc('created_at')
            ->take(6)
            ->values()
            ->map(fn ($s) => [
                'id' => $s->id,
                'name' => $s->name,
                'kind' => $s->kind,
                'amount' => (float) $s->amount,
                'status' => $s->status,
                'frequency' => $s->frequency,
                'created_at' => $s->created_at?->format('Y-m-d'),
            ])
            ->all();

        // --- Dépenses réelles (transactions comptabilisées) ---
        $tx = Transaction::where('household_id', $household->id)
            ->where('status', 'posted')
            ->whereIn('type', ['expense', 'refund'])
            ->get(['date', 'amount', 'category_id']);

        // Le champ « date » n'est pas casté dans le modèle Transaction :
        // on normalise chaque ligne en Carbon pour les comparaisons de période.
        foreach ($tx as $t) {
            $t->setAttribute('date', \Illuminate\Support\Carbon::parse($t->date));
        }

        $categories = Category::where('household_id', $household->id)->pluck('name', 'id');

        $monthStart = now()->startOfMonth();
        $lastMonthStart = now()->subMonthNoOverflow()->startOfMonth();

        // Dépenses du mois courant par catégorie.
        $thisMonth = $tx->filter(fn ($t) => $t->date >= $monthStart);
        $byCategory = [];
        foreach ($thisMonth as $t) {
            $label = (string) ($categories[$t->category_id] ?? 'Non catégorisé');
            if (! isset($byCategory[$label])) {
                $byCategory[$label] = 0.0;
            }
            $byCategory[$label] += (float) $t->amount;
        }
        uasort($byCategory, fn ($a, $b) => $b <=> $a);

        // Évolution des dépenses sur 12 mois glissants.
        $evolution = [];
        for ($i = 11; $i >= 0; $i--) {
            $ref = now()->subMonths($i)->startOfMonth();
            $rows = $tx->filter(fn ($t) => $t->date >= $ref && $t->date < $ref->copy()->addMonth());
            $evolution[] = [
                'month' => $ref->format('Y-m'),
                'label' => str_pad(mb_strtoupper(substr($ref->format('M Y'), 0, 3)), 9),
                'total' => round((float) $rows->sum('amount'), 2),
            ];
        }

        // Comparaison mois courant / mois précédent par catégorie.
        $lastMonth = $tx->filter(fn ($t) => $t->date >= $lastMonthStart && $t->date < $monthStart);
        $currentByCat = [];
        foreach ($thisMonth as $t) {
            $label = (string) ($categories[$t->category_id] ?? 'Non catégorisé');
            $currentByCat[$label] = round(($currentByCat[$label] ?? 0.0) + (float) $t->amount, 2);
        }
        $previousByCat = [];
        foreach ($lastMonth as $t) {
            $label = (string) ($categories[$t->category_id] ?? 'Non catégorisé');
            $previousByCat[$label] = round(($previousByCat[$label] ?? 0.0) + (float) $t->amount, 2);
        }
        $labels = array_keys($currentByCat + $previousByCat);
        usort($labels, fn ($a, $b) => (($currentByCat[$b] ?? 0.0) <=> ($currentByCat[$a] ?? 0.0))
            ?: strcmp($a, $b));
        $monthComparison = array_slice(array_map(fn ($l) => [
            'category' => $l,
            'current' => $currentByCat[$l] ?? 0.0,
            'previous' => $previousByCat[$l] ?? 0.0,
        ], $labels), 0, 8);

        // Coût annuel par fournisseur (charges + abonnements actifs).
        $annualByProvider = [];
        foreach ($active as $s) {
            $label = (string) ($s->merchant?->name ?? $s->name);
            if (! isset($annualByProvider[$label])) {
                $annualByProvider[$label] = 0.0;
            }
            $annualByProvider[$label] += round($s->monthlyEquivalent() * 12, 2);
        }
        uasort($annualByProvider, fn ($a, $b) => $b <=> $a);

        /** Répartition donut : top N + « Autres ». */
        $donut = function (iterable $items, int $top = 8): array {
            $rows = [];
            foreach ($items as $s) {
                $rows[] = ['name' => (string) ($s->merchant?->name ?? $s->name), 'value' => $s->monthlyEquivalent()];
            }
            usort($rows, fn ($a, $b) => $b['value'] <=> $a['value']);
            $out = array_slice($rows, 0, $top);
            if (count($rows) > $top) {
                $out[] = ['name' => 'Autres', 'value' => round((float) array_sum(array_column($rows, 'value')) - array_sum(array_column($out, 'value')), 2)];
            }
            return array_values(array_filter($out, fn ($r) => $r['value'] > 0));
        };

        // Map → liste [{name, value}] pour les barres horizontales.
        $mapToList = function (array $m, int $top = 10): array {
            $out = [];
            foreach (array_slice($m, 0, $top, true) as $k => $v) {
                $out[] = ['name' => (string) $k, 'value' => round((float) $v, 2)];
            }
            return $out;
        };

        return response()->json([
            'kpis' => [
                'charges_monthly' => $monthlyCharges,
                'subscriptions_monthly' => $monthlySubs,
                'recurring_total_monthly' => $recurringTotal,
                'estimated_yearly_cost' => round($recurringTotal * 12, 2),
                'active_charges_count' => $chargesActive->count(),
                'active_subscriptions_count' => $subsActive->count(),
                'overdue_count' => $overdue->count(),
                'overdue_amount' => round((float) $overdue->sum('amount'), 2),
                'due_soon_count' => $dueSoon->count(),
                'alert_days' => $alertDays,
                'upcoming_total_30d' => round(array_sum(array_map(fn ($u) => $u['amount'], array_filter($upcoming, fn ($u) => $u['days_until_due'] <= 30 && !$u['overdue']))), 2),
            ],
            'upcoming' => array_slice($upcoming, 0, 12),
            'recently_added' => $recent,
            'charts' => [
                'charges_breakdown' => $donut($chargesActive),
                'subscriptions_breakdown' => $donut($subsActive),
                'expenses_by_category' => $mapToList($byCategory, 10),
                'monthly_evolution' => $evolution,
                'month_comparison' => $monthComparison,
                'annual_by_provider' => $mapToList($annualByProvider, 8),
            ],
            'meta' => [
                'month_current' => now()->format('Y-m'),
                'month_previous' => now()->subMonthNoOverflow()->format('Y-m'),
            ],
        ]);
    }
}
