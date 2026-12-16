<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Une échéance récurrente générée (Phase A).
 * Une ligne = un prélèvement attendu à une date donnée.
 * La contrainte UNIQUE (subscription_id, due_date) empêche toute doublon,
 * y compris par injection directe en base.
 */
class RecurringOccurrence extends Model
{
    public const STATUS_PLANNED = 'planned';     // Prévu
    public const STATUS_PAID = 'paid';           // Payé
    public const STATUS_PENDING = 'pending';     // En attente
    public const STATUS_OVERDUE = 'overdue';     // En retard
    public const STATUS_CANCELLED = 'cancelled'; // Annulé
    public const STATUS_DISPUTED = 'disputed';   // Contesté

    public const ALL_STATUSES = [self::STATUS_PLANNED, self::STATUS_PAID, self::STATUS_PENDING,
        self::STATUS_OVERDUE, self::STATUS_CANCELLED, self::STATUS_DISPUTED];

    protected $fillable = [
        'household_id', 'subscription_id', 'due_date', 'amount', 'currency',
        'status', 'payment_log_id',
    ];

    protected $casts = [
        'due_date' => 'date',
        'amount' => 'decimal:2',
    ];

    public function subscription(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function household(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Household::class);
    }

    public function paymentLog(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(PaymentLog::class);
    }

    /** Statut effectif affiché : « overdue » prime sur « planned » si la date est passée. */
    public function effectiveStatus(): string
    {
        if ($this->status === self::STATUS_PLANNED && $this->due_date?->lt(now()->startOfDay())) {
            return self::STATUS_OVERDUE;
        }
        return $this->status;
    }

    public static function statusLabels(): array
    {
        return [
            self::STATUS_PLANNED => 'Prévu',
            self::STATUS_PAID => 'Payé',
            self::STATUS_PENDING => 'En attente',
            self::STATUS_OVERDUE => 'En retard',
            self::STATUS_CANCELLED => 'Annulé',
            self::STATUS_DISPUTED => 'Contesté',
        ];
    }
}
