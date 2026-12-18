<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Valorisation datée d'un actif — la seule source honnête de l'évolution
 * patrimoniale (aucune estimation automatique masquée comme réelle).
 */
class AssetValuation extends Model
{
    protected $fillable = ['household_id', 'asset_id', 'valued_at', 'value', 'source', 'note'];

    protected $casts = [
        'valued_at' => 'date',
        'value' => 'decimal:4',
    ];

    public function asset(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }
}
