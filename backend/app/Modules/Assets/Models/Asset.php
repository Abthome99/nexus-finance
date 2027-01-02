<?php

namespace App\Modules\Assets\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

#[Fillable(['household_id', 'name', 'category', 'value', 'valuation_date', 'source', 'notes'])]
class Asset extends Model
{
    public const CATEGORIES = ['immobilier', 'vehicule', 'epargne', 'investissement', 'objets', 'autre'];
    public const SOURCES = ['manual', 'imported', 'estimated'];

    protected $keyType = 'string';
    public $incrementing = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'value' => 'decimal:4',
            'valuation_date' => 'date:Y-m-d',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $asset): void {
            $asset->id ??= Str::uuid()->toString();
        });
    }
}