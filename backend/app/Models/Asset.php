<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Asset extends Model
{
    public const TYPES = ['immobilier', 'vehicule', 'epargne', 'compte', 'investissement', 'objet_valeur', 'autre'];

    protected $fillable = [
        'household_id', 'name', 'type', 'acquisition_date',
        'current_value', 'currency', 'notes',
    ];

    protected $casts = [
        'acquisition_date' => 'date',
        'current_value' => 'decimal:4',
    ];

    public function household(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Household::class);
    }

    /** Historique daté des valorisations (source de l'évolution patrimoniale). */
    public function valuations(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(AssetValuation::class)->latest('valued_at');
    }
}
