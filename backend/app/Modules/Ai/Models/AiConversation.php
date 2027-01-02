<?php

namespace App\Modules\Ai\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

#[Fillable(['household_id', 'title', 'model'])]
class AiConversation extends Model
{
    protected $keyType = 'string';
    public $incrementing = false;

    protected static function booted(): void
    {
        static::creating(function (self $conversation): void {
            $conversation->id ??= Str::uuid()->toString();
        });
    }

    /** @return \Illuminate\Database\Eloquent\Relations\HasMany<AiMessage, $this> */
    public function messages(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(AiMessage::class)->orderBy('created_at');
    }
}