<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BankImportItem extends Model
{
    public const DECISIONS = ['pending', 'accepted', 'rejected'];

    protected $fillable = [
        'import_file_id', 'row_index', 'raw_line', 'parsed_date', 'description',
        'amount', 'balance', 'dedupe_key', 'is_duplicate', 'direction',
        'suggested_category_id', 'decision', 'transaction_id', 'reviewed_at',
    ];

    protected $casts = [
        'parsed_date' => 'date',
        'amount' => 'decimal:4',
        'balance' => 'decimal:4',
        'is_duplicate' => 'boolean',
        'row_index' => 'integer',
    ];

    public function file()
    {
        return $this->belongsTo(BankImportFile::class, 'import_file_id');
    }
}