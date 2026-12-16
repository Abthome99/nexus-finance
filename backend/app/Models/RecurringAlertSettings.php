<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RecurringAlertSettings extends Model
{
    protected $table = 'recurring_alert_settings';

    protected $fillable = [
        'household_id', 'threshold_30', 'threshold_15', 'threshold_7',
        'threshold_3', 'threshold_day_of_due', 'alert_missed',
        'alert_trial_end', 'specific_flags',
    ];

    protected $casts = [
        'threshold_30' => 'boolean', 'threshold_15' => 'boolean',
        'threshold_7' => 'boolean', 'threshold_3' => 'boolean',
        'threshold_day_of_due' => 'boolean', 'alert_missed' => 'boolean',
        'alert_trial_end' => 'boolean', 'specific_flags' => 'array',
    ];

    /** Réglages par défaut conformes à la spec §8 (30/15/7/3 + jour J + manqué + essai). */
    public static function defaults(): array
    {
        return [
            'threshold_30' => true, 'threshold_15' => true, 'threshold_7' => true,
            'threshold_3' => true, 'threshold_day_of_due' => true, 'alert_missed' => true,
            'alert_trial_end' => true,
            'specific_flags' => ['price_increase' => true, 'double_debit' => true, 'forgotten' => true],
        ];
    }

    public function household(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Household::class);
    }
}
