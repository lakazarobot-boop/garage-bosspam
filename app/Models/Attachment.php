<?php

namespace App\Models;

use App\Models\Concerns\AReferencePublique;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Photo jointe à un véhicule, un rendez-vous ou une demande. Stockée sur le disque PRIVÉ, servie seulement après
 * contrôle d'accès (cahier § 7). Référence PJ-…
 */
class Attachment extends Model
{
    use AReferencePublique, SoftDeletes;

    protected const PREFIXE_REFERENCE = 'PJ';

    protected $guarded = ['id', 'ref'];

    protected function casts(): array
    {
        return ['size' => 'integer'];
    }

    public function attachable(): MorphTo
    {
        return $this->morphTo('attachable', 'attachable_type', 'attachable_id');
    }

    /** Un navigateur sait-il l'afficher ? (HEIC non converti : seulement à télécharger) */
    public function estAffichable(): bool
    {
        return in_array($this->mime, ['image/jpeg', 'image/png', 'image/webp'], true);
    }
}
