<?php

namespace App\Modules\Projects\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

#[Fillable(['household_id', 'project_id', 'uploaded_by', 'kind', 'file_path', 'original_name', 'mime', 'size', 'note', 'folder_id'])]
class ProjectDocument extends Model
{
    public const KINDS = ['devis', 'contrat', 'facture', 'justificatif', 'photo', 'autre'];

    protected $keyType = 'string';
    public $incrementing = false;

    protected static function booted(): void
    {
        static::creating(function (self $document): void {
            $document->id ??= Str::uuid()->toString();
        });
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<\App\Models\User, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'uploaded_by');
    }

    /** @return BelongsTo<ProjectDocumentFolder, $this> */
    public function folder(): BelongsTo
    {
        return $this->belongsTo(ProjectDocumentFolder::class, 'folder_id');
    }
}
