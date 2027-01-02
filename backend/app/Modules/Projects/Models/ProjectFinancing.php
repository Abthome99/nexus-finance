<?php

namespace App\Modules\Projects\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

#[Fillable(['household_id', 'project_id', 'kind', 'label', 'amount', 'funded_on', 'note'])]
class ProjectFinancing extends Model
{
    public const KINDS = ['apport', 'pret', 'subvention', 'vente', 'autre'];

    protected $keyType = 'string';
    public $incrementing = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'amount'    => 'decimal:4', // décimal strict (règle 2) — jamais flottant
            'funded_on' => 'date:Y-m-d',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $financing): void {
            $financing->id ??= Str::uuid()->toString();
        });
    }
}
