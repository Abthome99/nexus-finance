<?php

namespace App\Modules\Imports\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

#[Fillable(['household_id', 'filename', 'source', 'file_path', 'status', 'total_rows', 'imported_rows'])]
class ImportJob extends Model
{
    public const STATUSES = ['pending', 'imported', 'rejected'];

    protected $keyType = 'string';
    public $incrementing = false;

    protected static function booted(): void
    {
        static::creating(function (self $job): void {
            $job->id ??= Str::uuid()->toString();
        });
    }

    /** @return BelongsTo<\App\Modules\Workspaces\Models\Household, $this> */
    public function household(): BelongsTo
    {
        return $this->belongsTo(\App\Modules\Workspaces\Models\Household::class);
    }

    /** @return \Illuminate\Database\Eloquent\Relations\HasMany<ImportItem, $this> */
    public function items(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ImportItem::class)->orderBy('row_index');
    }
}