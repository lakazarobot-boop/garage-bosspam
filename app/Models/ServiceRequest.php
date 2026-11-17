<?php

namespace App\Models;

use App\Enums\StatutDemande;
use App\Models\Concerns\AReferencePublique;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Demande d'un visiteur (cahier M2). Référence DEM-… Détruite 24 mois après le dernier échange si elle n'a pas été
 * convertie (cahier § 7.1, étape 6). Aucun champ « fillable » : écritures explicites.
 */
class ServiceRequest extends Model
{
    use AReferencePublique;

    protected const PREFIXE_REFERENCE = 'DEM';

    protected function casts(): array
    {
        return [
            'status' => StatutDemande::class,
            'vehicle_year' => 'integer',
            'consent_at' => 'datetime',
            'handled_at' => 'datetime',
            'last_exchange_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Service, $this> */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /** @return BelongsTo<Client, $this> */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class)->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function traitePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by_user_id');
    }

    public function photos(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable')->latest('id');
    }

    public function nomComplet(): string
    {
        return $this->first_name.' '.$this->last_name;
    }

    public function vehicule(): ?string
    {
        $texte = trim($this->vehicle_make.' '.$this->vehicle_model.' '.($this->vehicle_year ?? ''));

        return $texte === '' ? null : $texte;
    }
}
