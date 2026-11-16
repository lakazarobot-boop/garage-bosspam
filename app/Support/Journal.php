<?php

namespace App\Support;

use App\Enums\ActionJournal;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Écrit dans le journal d'activité (cahier M11).
 *
 * L'auteur est TOUJOURS passé par l'appelant : null quand c'est le client lui-même ou le système.
 * (Ne jamais le déduire de la session : un même navigateur peut être connecté aux deux portes.)
 */
final class Journal
{
    /** @param  array<string, mixed>  $details  références et noms de champs seulement, jamais de valeur personnelle */
    public static function consigner(?User $auteur, ActionJournal $action, ?Model $sujet = null, array $details = []): ActivityLog
    {
        if ($sujet && isset($sujet->ref)) {
            $details = ['ref' => $sujet->ref] + $details;
        }

        return ActivityLog::create([
            'user_id' => $auteur?->getKey(),
            'action' => $action,
            'subject_type' => $sujet?->getMorphClass(),
            'subject_id' => $sujet?->getKey(),
            'details' => $details ?: null,
        ]);
    }
}
