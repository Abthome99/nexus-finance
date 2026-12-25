<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Transaction extends Model
{
    protected $fillable = ['household_id', 'date', 'type', 'account_id_from', 'account_id_to', 'amount', 'description', 'journal_line_id', 'category_id', 'status', 'source', 'external_ref', 'created_by', 'occurrence_id', 'project_id'];

    /** Ligne du journal partie double associée à cette transaction. */
    public function line(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(\App\Models\JournalLine::class, 'journal_line_id');
    }
}
