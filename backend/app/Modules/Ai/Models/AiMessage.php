<?php

namespace App\Modules\Ai\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

#[Fillable(['ai_conversation_id', 'role', 'content', 'meta'])]
class AiMessage extends Model
{
    public const ROLES = ['user', 'assistant', 'system'];

    protected $keyType = 'string';
    public $incrementing = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['meta' => 'array'];
    }

    protected static function booted(): void
    {
        static::creating(function (self $message): void {
            $message->id ??= Str::uuid()->toString();
        });
    }
}