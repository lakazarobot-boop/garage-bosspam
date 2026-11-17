<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Journal d'un rendez-vous (modélisation § 3) : qui, quoi, de quel statut à quel statut. */
class AppointmentEvent extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['changes' => 'array', 'created_at' => 'datetime'];
    }

    /** @return BelongsTo<Appointment, $this> */
    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    /** Le membre du personnel, quand l'acteur est le garage (sinon null). */
    public function personnel(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function libelle(): string
    {
        return match ($this->action) {
            'cree' => $this->actor_type === 'garage' ? 'Pris par le garage' : 'Réservé par le client',
            'modifie_par_client' => 'Modifié par le client',
            'annule_par_client' => 'Annulé par le client',
            'accepte' => 'Accepté',
            'refuse' => 'Refusé',
            'annule_par_garage' => 'Annulé par le garage',
            'modifie_par_garage' => 'Modifié par le garage',
            'propose' => 'Autre date proposée',
            'proposition_acceptee' => 'Autre date acceptée par le client',
            'proposition_refusee' => 'Autre date refusée par le client',
            'proposition_expiree' => 'Autre date restée sans réponse',
            'proposition_retiree' => 'Autre date retirée par le garage',
            'termine' => 'Terminé',
            'absent' => 'Client absent',
            default => $this->action,
        };
    }

    public function auteur(): string
    {
        return match ($this->actor_type) {
            'garage' => $this->personnel?->name ?? 'Le garage',
            'client' => 'Le client',
            default => 'Automatique',
        };
    }
}
