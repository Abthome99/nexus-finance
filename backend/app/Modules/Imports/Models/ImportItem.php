<?php

namespace App\Modules\Imports\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

#[Fillable(['import_job_id', 'row_index', 'entry_date', 'label', 'amount', 'inferred_type', 'category', 'status', 'transaction_id', 'dedup_hash'])]
class ImportItem extends Model
{
    public const STATUSES = ['pending', 'imported', 'duplicate', 'rejected'];

    protected $keyType = 'string';
    public $incrementing = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'entry_date' => 'date:Y-m-d',
            'amount' => 'decimal:4',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $item): void {
            $item->id ??= Str::uuid()->toString();
        });
    }

    /** @return BelongsTo<ImportJob, $this> */
    public function job(): BelongsTo
    {
        return $this->belongsTo(ImportJob::class, 'import_job_id');
    }
}