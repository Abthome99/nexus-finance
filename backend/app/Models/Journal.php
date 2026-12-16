<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Journal extends Model
{
    protected $fillable = ['household_id', 'date', 'description', 'source', 'external_ref', 'status'];

    public function lines(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(JournalLine::class)->orderBy('id');
    }

    /** Équilibre du journal : true si sum(debits) == sum(credits).
     *  NB : requête directe (pas via lines() qui porte un orderBy incompatible avec l'agrégat). */
    public function isBalanced(): bool
    {
        $sums = JournalLine::where('journal_id', $this->id)
            ->selectRaw('COALESCE(SUM(debit),0) AS d, COALESCE(SUM(credit),0) AS c')
            ->first();

        if (! $sums) {
            return false; // journal sans lignes : non équilibré par définition
        }

        return bccomp(number_format((float) $sums->d, 4, '.', ''), number_format((float) $sums->c, 4, '.', ''), 4) === 0;
    }
}
