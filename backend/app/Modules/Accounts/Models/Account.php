<?php

namespace App\Modules\Accounts\Models;

use App\Modules\Workspaces\Models\Household;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

#[Fillable(['household_id', 'name', 'type', 'currency', 'initial_balance', 'account_code'])]
class Account extends Model
{
    public const TYPES = ['courant', 'epargne', 'espece', 'carte', 'credit', 'investissement', 'placement', 'actif', 'passif'];

    protected $keyType = 'string';
    public $incrementing = false;

    protected static function booted(): void
    {
        static::creating(function (self $account): void {
            $account->id ??= Str::uuid()->toString();
            // Code ledger unique généré automatiquement si non fourni.
            $account->account_code ??= 'ACC-'.strtoupper(Str::random(8));
        });
    }

    /** @return BelongsTo<Household, $this> */
    public function household(): BelongsTo
    {
        return $this->belongsTo(Household::class);
    }
}