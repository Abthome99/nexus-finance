<?php

namespace App\Modules\Transactions\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

#[Fillable([
    'household_id', 'account_id', 'account_id_to', 'type', 'amount',
    'entry_date', 'description', 'category', 'payment_method', 'status', 'source', 'journal_line_id', 'project_id', 'payment_stage',
    'notes',
])]
class Transaction extends Model
{
    use SoftDeletes;

    public const TYPES = ['revenu', 'depense', 'virement', 'remboursement'];

    /** §4A volet 7 : stade de règlement — acompte (versement partiel) ou solde (règlement final). */
    public const PAYMENT_STAGES = ['acompte', 'solde'];

    protected $keyType = 'string';
    public $incrementing = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'entry_date' => 'date:Y-m-d',
            'amount'     => 'decimal:4',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $transaction): void {
            $transaction->id ??= Str::uuid()->toString();
        });
    }

    /** @return BelongsTo<Account, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(\App\Modules\Accounts\Models\Account::class, 'account_id');
    }
}