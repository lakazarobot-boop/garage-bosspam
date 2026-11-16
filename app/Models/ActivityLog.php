<?php

namespace App\Models;

use App\Enums\ActionJournal;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Une ligne du journal d'activité (cahier M11). On n'écrit jamais de valeur personnelle dans
 * `details` : des références et des noms de champs seulement. Gardé 12 mois (cahier § 7.1).
 */
#[Fillable(['user_id', 'action', 'subject_type', 'subject_id', 'details'])]
class ActivityLog extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'action' => ActionJournal::class,
            'details' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function sujet(): MorphTo
    {
        return $this->morphTo('sujet', 'subject_type', 'subject_id');
    }

    /** Référence du sujet au moment de l'action : elle reste lisible même si le sujet a disparu. */
    public function refSujet(): ?string
    {
        return $this->details['ref'] ?? null;
    }
}
