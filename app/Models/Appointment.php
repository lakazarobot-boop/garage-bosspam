<?php

namespace App\Models;

use App\Enums\StatutRendezVous;
use App\Enums\TypePrix;
use App\Enums\ZoneDeplacement;
use App\Models\Concerns\AReferencePublique;
use App\Support\Estimation;
use Carbon\CarbonInterface;
use Database\Factories\AppointmentFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Rendez-vous (cahier M6, modélisation § 2.1 et § 3). Référence RDV-… Les prix, battement, taux et frais sont
 * COPIÉS à la réservation (§ 2.3). Tout changement de statut passe par App\Support\TransitionRendezVous.
 * Aucun champ « fillable » : chaque écriture est explicite (forceFill) dans la transition.
 */
class Appointment extends Model
{
    /** @use HasFactory<AppointmentFactory> */
    use AReferencePublique, HasFactory, SoftDeletes;

    protected const PREFIXE_REFERENCE = 'RDV';

    protected function casts(): array
    {
        return [
            'status' => StatutRendezVous::class,
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'buffer_minutes' => 'integer',
            'travel_zone' => ZoneDeplacement::class,
            'travel_fee_cents' => 'integer',
            'price_type' => TypePrix::class,
            'price_cents' => 'integer',
            'price_shown' => 'boolean',
            'tax_rates' => 'array',
            'mileage_at_service' => 'integer',
        ];
    }

    /** @return BelongsTo<Client, $this> */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class)->withTrashed(); // un client à la corbeille garde son nom sur ses rendez-vous
    }

    /** @return BelongsTo<Vehicle, $this> */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class)->withTrashed();
    }

    /** @return BelongsTo<Service, $this> */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /** @return HasMany<AppointmentEvent, $this> */
    public function evenements(): HasMany
    {
        return $this->hasMany(AppointmentEvent::class)->latest('created_at')->latest('id');
    }

    /** @return HasMany<AppointmentProposal, $this> */
    public function propositions(): HasMany
    {
        return $this->hasMany(AppointmentProposal::class);
    }

    public function photos(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable')->latest('id');
    }

    /** @param  Builder<Appointment>  $requete */
    public function scopeQuiRetiennent(Builder $requete): void
    {
        $requete->whereIn('status', array_map(fn ($s) => $s->value, StatutRendezVous::quiRetiennent()));
    }

    /** @param  Builder<Appointment>  $requete */
    public function scopeAVenir(Builder $requete): void
    {
        $requete->where('starts_at', '>=', now())->quiRetiennent()->orderBy('starts_at');
    }

    /** L'autre date proposée par le garage qui attend la réponse du client (D14). */
    public function propositionEnAttente(): HasOne
    {
        return $this->hasOne(AppointmentProposal::class)->ofMany(['id' => 'max'], fn ($q) => $q->where('status', 'en_attente'));
    }

    /** @return HasOne<AppointmentEvent, $this> */
    public function dernierEvenement(): HasOne
    {
        return $this->hasOne(AppointmentEvent::class)->latestOfMany();
    }

    /**
     * Lien d'itinéraire vers l'adresse (« la route du jour », modélisation § 8). Google Maps marche sur iPhone et
     * Android ; l'adresse n'est transmise à Google que si le garagiste touche le lien.
     */
    public function lienItineraire(): string
    {
        return 'https://www.google.com/maps/dir/?api=1&destination='.rawurlencode($this->address_line.', '.$this->city.', QC '.$this->postal_code);
    }

    public function dureeMinutes(): int
    {
        return (int) $this->starts_at->diffInMinutes($this->ends_at);
    }

    /**
     * Pourquoi ce rendez-vous attend le garage (boîte « À traiter ») : d'après la dernière ligne de son journal.
     * Charger `dernierEvenement` avant, pour une liste.
     */
    public function raisonATraiter(): string
    {
        return match ($this->dernierEvenement?->action) {
            'modifie_par_client' => 'Modifié par le client',
            'proposition_refusee' => 'Autre date refusée',
            'proposition_expiree' => 'Autre date restée sans réponse',
            default => 'Nouvelle réservation',
        };
    }

    /** Fin du créneau retenu, temps de route compris. */
    public function finOccupee(): CarbonInterface
    {
        return $this->ends_at->copy()->addMinutes($this->buffer_minutes);
    }

    /** Le client peut-il encore le modifier ou l'annuler lui-même ? (D8 : plus de 48 h avant, délai réglable) */
    public function modifiableParLeClient(?CarbonInterface $maintenant = null): bool
    {
        return in_array($this->status, [StatutRendezVous::EnAttente, StatutRendezVous::Confirme], true)
            && $this->starts_at->gt(($maintenant ?? now())->copy()->addHours((int) reglage('rdv.delai_modification_heures')));
    }

    /** L'estimation figée à la réservation. */
    public function estimation(): Estimation
    {
        return new Estimation(
            $this->price_shown && $this->price_type->demandeUnMontant() ? $this->price_cents : null,
            $this->travel_fee_cents,
            $this->tax_rates,
        );
    }
}
