<?php

namespace App\Models\Concerns;

use App\Support\ReferencePublique;

/**
 * Donne au modèle une référence publique unique, utilisée comme clé de route.
 * Le modèle déclare son préfixe : `protected const PREFIXE_REFERENCE = 'CL';`
 */
trait AReferencePublique
{
    public static function bootAReferencePublique(): void
    {
        static::creating(function ($modele): void {
            if (! empty($modele->ref)) {
                return;
            }

            do {
                $ref = ReferencePublique::generer(static::PREFIXE_REFERENCE);
            } while (static::withoutGlobalScopes()->where('ref', $ref)->exists());

            $modele->ref = $ref;
        });
    }

    public function getRouteKeyName(): string
    {
        return 'ref';
    }
}
