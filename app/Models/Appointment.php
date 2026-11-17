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

    /**
     * Le rappel de la veille suit la date : un rendez-vous déplacé (par le garage, le client, une proposition
     * acceptée, le calendrier) aura le sien la veille de sa nouvelle date (revue Pat, étape 6, D5).
     */
    protected static function booted(): void
    {
        static::saving(function (Appointment $rdv) {
            if ($rdv->exists && $rdv->isDirty('starts_at') && ! $rdv->isDirty('reminder_sent_at')) {
                $rdv->reminder_sent_at = null;
            }
        });
    }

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
            'reminder_sent_at' => 'datetime',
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

    /**
     * À venir : pas encore commencé, OU une autre date proposée encore à venir (sa date d'origine a pu passer : le
     * client doit quand même voir la proposition, et elle compte dans son plafond — revue Pat, étape 4, P7).
     *
     * @param  Builder<Appointment>  $requete
     */
    public function scopeAVenir(Builder $requete): void
    {
        $requete->quiRetiennent()
            ->where(fn (Builder $q) => $q->where('starts_at', '>=', now())
                ->orWhereHas('propositions', fn (Builder $p) => $p->where('status', 'en_attente')->where('starts_at', '>=', now())))
            ->orderBy('starts_at');
    }

    /** L'autre date proposée par le garage qui attend la réponse du client (D14). */
    public function propositionEnAttente(): HasOne
    {
        return $this->hasOne(AppointmentProposal::class)->ofMany(['id' => 'max'], fn ($q) => $q->where('status', 'en_attente'));
    }

    /**
     * Ce qui l'a mis (ou remis) EN ATTENTE : une retouche du garage qui laisse le statut tel quel ne compte pas
     * (revue Pat, étape 4, P14).
     *
     * @return HasOne<AppointmentEvent, $this>
     */
    public function dernierEvenement(): HasOne
    {
        return $this->hasOne(AppointmentEvent::class)->ofMany(['id' => 'max'], fn ($q) => $q
            ->whereIn('action', ['cree', 'modifie_par_client', 'proposition_refusee', 'proposition_expiree', 'proposition_retiree']));
    }

    /**
     * Version de ce que le garage a sous les yeux (revue Pat, étape 4, P2 et P3) : revérifiée sous verrou avant
     * d'accepter ou d'enregistrer une modification. Charger `propositionEnAttente` avant, pour une liste.
     */
    public function empreinte(): string
    {
        $proposition = $this->relationLoaded('propositionEnAttente')
            ? $this->propositionEnAttente?->id
            : AppointmentProposal::query()->where('appointment_id', $this->id)->where('status', 'en_attente')->max('id');

        return sha1(json_encode([
            $this->status->value, $this->starts_at?->format('Y-m-d H:i'), $this->ends_at?->format('Y-m-d H:i'), $this->buffer_minutes,
            $this->service_id, $this->vehicle_id, $this->address_line, $this->city, $this->postal_code, $this->travel_fee_cents,
            $this->price_cents, $this->client_notes, $this->internal_notes, $this->updated_at?->format('Y-m-d H:i:s'), $proposition,
        ]));
    }

    /** Aucun rendez-vous plus récent de ce véhicule n'est déjà terminé : son relevé peut mettre le véhicule à jour. */
    public function estLeDernierRelevePossible(): bool
    {
        return $this->vehicle_id === null || ! self::query()->where('vehicle_id', $this->vehicle_id)->whereKeyNot($this->id)
            ->where('status', StatutRendezVous::Termine->value)->where('starts_at', '>', $this->starts_at)->exists();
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
            'proposition_retiree' => 'Autre date retirée par le garage',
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
