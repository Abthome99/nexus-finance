<?php

namespace App\Modules\Projects\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

#[Fillable(['household_id', 'project_id', 'user_id', 'action', 'entity_type', 'entity_id', 'payload'])]
class ProjectActivity extends Model
{
    /** Verbs métier — presented in French by the API. */
    public const ACTIONS = [
        'projet.cree'        => 'Projet créé',
        'projet.modifie'     => 'Projet modifié',
        'projet.supprime'    => 'Projet supprimé',
        'projet.duplique'    => 'Projet dupliqué',
        'tache.creee'        => 'Tâche créée',
        'tache.modifiee'     => 'Tâche modifiée',
        'tache.supprimee'    => 'Tâche supprimée',
        'commentaire.ajoute' => 'Commentaire ajouté',
        'document.uploade'   => 'Document ajouté',
        'document.supprime'  => 'Document supprimé',
        'ligne_budget.creee'   => 'Ligne de budget créée',
        'ligne_budget.modifiee' => 'Ligne de budget modifiée',
        'ligne_budget.supprimee' => 'Ligne de budget supprimée',
        'financement.ajoute' => 'Financement ajouté',
        'financement.supprime'  => 'Financement supprimé',
        'dossier.cree'        => 'Dossier de documents créé',
        'dossier.supprime'    => 'Dossier de documents supprimé',
    ];

    protected $keyType = 'string';
    public $incrementing = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'payload' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $activity): void {
            $activity->id ??= Str::uuid()->toString();
        });
    }

    /** Journalisation traçable (volet 11) — auteur explicite, jamais supposable côté client. */
    public static function log(
        string $householdId,
        string $projectId,
        ?int $userId,
        string $action,
        ?string $entityType = null,
        ?string $entityId = null,
        array $payload = [],
    ): void {
        self::create([
            'household_id' => $householdId,
            'project_id'   => $projectId,
            'user_id'      => $userId,
            'action'       => $action,
            'entity_type'  => $entityType,
            'entity_id'    => $entityId,
            'payload'      => $payload === [] ? null : $payload,
        ]);
    }

    /** @return BelongsTo<\App\Models\User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'user_id');
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
