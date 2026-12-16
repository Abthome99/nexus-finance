<?php

namespace App\Models;

use DateTimeImmutable;
use Illuminate\Database\Eloquent\Model;

class Subscription extends Model
{
    public const STATUS_ACTIVE = 'active';
    /** @deprecated conservé pour compatibilité descendante → équivalent de suspended. */
    public const STATUS_PAUSED = 'paused';
    public const STATUS_SUSPENDED = 'suspended';
    public const STATUS_TRIAL = 'trial';           // en période d'essai
    public const STATUS_CANCELLED = 'cancelled';   // résiliée
    public const STATUS_TERMINATED = 'terminated'; // terminée (fin naturelle du contrat)
    public const STATUS_EXPIRED = 'expired';       // expiré (fin de vie du contrat)
    public const STATUS_ARCHIVED = 'archived';     // archivée

    public const KIND_CHARGE = 'charge';
    public const KIND_SUBSCRIPTION = 'subscription';

    protected $fillable = [
        'household_id', 'name', 'merchant_id', 'frequency', 'kind', 'amount',
        'currency', 'first_charge', 'start_date', 'end_date', 'next_due_date',
        'last_paid_at', 'status', 'category_id', 'account_id', 'notes',
        'payment_method', 'contract_reference', 'client_number',
        'document_filename', 'document_original',
        'subscribed_at', 'trial_end_date', 'renewal_conditions',
        'custom_interval', 'custom_unit',
    ];

    public const PAYMENT_METHODS = [
        'prelevement' => 'Prélèvement automatique',
        'carte' => 'Carte bancaire',
        'virement' => 'Virement',
        'cheque' => 'Chèque',
        'especes' => 'Espèces',
        'autre' => 'Autre',
    ];

    /** Libellés français des statuts (legacy « paused » rendu comme « Suspendue »). */
    public static function statusLabels(): array
    {
        return [
            self::STATUS_ACTIVE => 'Active',
            self::STATUS_PAUSED => 'Suspendue',
            self::STATUS_SUSPENDED => 'Suspendue',
            self::STATUS_TRIAL => 'En période d\u2019essai',
            self::STATUS_CANCELLED => 'Résiliiée',
            self::STATUS_TERMINATED => 'Terminée',
            self::STATUS_EXPIRED => 'Expiré(e)',
            self::STATUS_ARCHIVED => 'Archivée',
        ];
    }

    /** Un abonnement est-il actuellement en période d'essai (date de fin non dépassée) ? */
    public function inTrial(): bool
    {
        return $this->status === self::STATUS_TRIAL
            && $this->trial_end_date !== null
            && $this->trial_end_date >= now()->startOfDay();
    }

    /** Jours restants avant la fin de la période d'essai (null si hors essai). */
    public function trialDaysLeft(): ?int
    {
        if (! $this->inTrial() && $this->trial_end_date === null) {
            return null;
        }
        if ($this->trial_end_date === null) {
            return null;
        }
        $end = new \DateTimeImmutable($this->trial_end_date->format('Y-m-d'));
        $today = new \DateTimeImmutable('today');
        $diff = (int) $today->diff($end)->days * ($end < $today ? -1 : 1);
        return max(0, $diff);
    }

    protected $casts = [
        'amount' => 'decimal:2',
        'first_charge' => 'date',
        'next_due_date' => 'date',
        'last_paid_at' => 'date',
        'custom_interval' => 'integer',
    ];

    /** Unités admises pour la fréquence personnalisée. */
    public const CUSTOM_UNITS = ['days', 'months', 'years'];

    public function category(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function account(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function merchant(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    /** Historique des paiements de cette charge (table payment_logs). */
    public function paymentLogs(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(PaymentLog::class)->latest('paid_at');
    }

    /** Libellés français des fréquences (spec §6). */
    public static function frequencyLabels(): array
    {
        return [
            'daily' => 'Quotidien',
            'weekly' => 'Hebdomadaire',
            'bi_weekly' => 'Toutes les 2 semaines',
            'monthly' => 'Mensuel',
            'bi_monthly' => 'Tous les 2 mois',
            'quarterly' => 'Trimestriel',
            'semi_annual' => 'Semestriel',
            'yearly' => 'Annuel',
            'biennial' => 'Tous les 2 ans',
            'custom' => 'Personnalisée',
        ];
    }

    /**
     * Intervalle d'un cycle complet, source de vérité unique utilisée par
     * advanceNextDue() ET le générateur d'échéances : gère les dates réelles
     * (Carbon borne automatiquement les fins de mois / années bissextiles).
     *
     * @return array{0:int,1:string} [valeur, unité days|months|years]
     */
    public function cycleInterval(): array
    {
        return match ($this->frequency) {
            'daily' => [1, 'days'],
            'weekly' => [7, 'days'],
            'bi_weekly' => [14, 'days'],
            'monthly' => [1, 'months'],
            'bi_monthly' => [2, 'months'],
            'quarterly' => [3, 'months'],
            'semi_annual' => [6, 'months'],
            'yearly' => [1, 'years'],
            'biennial' => [2, 'years'],
            'custom' => [
                max(1, (int) ($this->custom_interval ?? 1)),
                in_array($this->custom_unit, self::CUSTOM_UNITS, true) ? (string) $this->custom_unit : 'months',
            ],
            default => [1, 'months'],
        };
    }

    /** Nombre de jours moyens d'un cycle (base : année grégorienne 365,25 j). */
    private const AVG_MONTH_DAYS = 30.4375;

    /** Nombre de mois entre deux échéances — calculé depuis l'intervalle réel du cycle. */
    public function monthsPerCycle(): float
    {
        [$value, $unit] = $this->cycleInterval();
        $daysInCycle = match ($unit) {
            'days' => (float) $value,
            'months' => $value * self::AVG_MONTH_DAYS,
            default => $value * self::AVG_MONTH_DAYS * 12, // years
        };

        return round($daysInCycle / self::AVG_MONTH_DAYS, 4);
    }

    /** Coût normalisé en euros par mois — base de comparaison entre fréquences. */
    public function monthlyEquivalent(): float
    {
        return round((float) $this->amount / $this->monthsPerCycle(), 2);
    }

    /**
     * Décalage next_due_date d'un cycle complet, sur dates réelles.
     * Règle métier « facturation » : pour un cycle en mois/années, le jour est
     * borné à la fin du mois cible — 31/01 devient 28–29/02 selon l'année,
     * jamais de débordement vers le mois suivant (comportement par défaut de PHP).
     */
    public function advanceNextDue(?string $from = null): string
    {
        $base = new DateTimeImmutable($from ?? ($this->next_due_date?->format('Y-m-d') ?? $this->first_charge?->format('Y-m-d') ?? 'today'));

        [$value, $unit] = $this->cycleInterval();

        if ($unit === 'days') {
            return $base->modify("+$value day(s)")->format('Y-m-d');
        }

        // Cycles en mois / années : clamp du jour sur la fin du mois cible.
        $stepMonths = ($unit === 'years') ? $value * 12 : $value;
        $targetMonthIndex = ((int) $base->format('Y') * 12 + (int) $base->format('n') - 1) + $stepMonths;
        $year = intdiv($targetMonthIndex, 12);
        $month = ($targetMonthIndex % 12) + 1;

        $firstOfTarget = new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month));
        $lastDay = (int) $firstOfTarget->modify('last day of this month')->format('j');
        $day = min((int) $base->format('j'), $lastDay);

        return sprintf('%04d-%02d-%02d', $year, $month, $day);
    }

    /** Jours restants avant échéance (négatif = en retard). */
    public function daysUntilDue(): int
    {
        if (! $this->next_due_date) {
            return PHP_INT_MAX;
        }
        $today = new DateTimeImmutable('today');
        $due = DateTimeImmutable::createFromFormat('Y-m-d', $this->next_due_date->format('Y-m-d')) ?: $today;

        return (int) $today->diff($due)->days * ($due < $today ? -1 : 1);
    }
}
