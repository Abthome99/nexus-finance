<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BankImportFile extends Model
{
    public const STATUSES = ['pending', 'processed', 'rejected', 'failed'];

    protected $fillable = [
        'household_id', 'filename', 'source_type', 'storage_path', 'account_id',
        'status', 'items_total', 'items_accepted', 'items_rejected', 'error_message',
    ];

    protected $casts = ['items_total' => 'integer', 'items_accepted' => 'integer', 'items_rejected' => 'integer'];

    public function items()
    {
        return $this->hasMany(BankImportItem::class, 'import_file_id');
    }

    public function account()
    {
        return $this->belongsTo(Account::class);
    }
}