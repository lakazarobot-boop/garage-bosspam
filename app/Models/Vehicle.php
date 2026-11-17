<?php

namespace App\Models;

use App\Enums\EtatVidange;
use App\Enums\SaisonPneus;
use App\Models\Concerns\AReferencePublique;
use Carbon\CarbonInterface;
use Database\Factories\VehicleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Véhicule d'un client (cahier M5, D15) : base, suivi de vidange, pneus, photos, notes. Référence VH-…
 * Supprimé par le client : corbeille de 30 jours (cahier § 7.1).
 */
#[Fillable(['make', 'model', 'year', 'plate', 'vin', 'mileage', 'oil_last_change_date', 'oil_last_change_km',
    'oil_interval_km', 'oil_interval_months', 'oil_reminders_enabled', 'tire_size', 'tire_season', 'tires_on_rims', 'notes'])]
class Vehicle extends Model
{
    /** @use HasFactory<VehicleFactory> */
    use AReferencePublique, HasFactory, SoftDeletes;

    protected const PREFIXE_REFERENCE = 'VH';

    /** Intervalles proposés (cahier M5) ; tout autre nombre = « libre ». */
    public const INTERVALLES_KM = [5000, 8000, 10000, 12000];

    /**
     * LCAP : le consentement aux rappels de vidange est DATÉ (preuve). Le retirer GARDE la date du consentement (c'est
     * à l'expéditeur de prouver qu'un rappel déjà parti était consenti) et date le retrait ; le redonner repart d'une
     * nouvelle date (revue Pat, étape 3, point 6 ; étape 6, D12). Une nouvelle vidange enregistrée remet le rappel à
     * zéro : le prochain cycle aura le sien.
     */
    protected static function booted(): void
    {
        static::saving(function (Vehicle $vehicule) {
            if ($vehicule->isDirty('oil_reminders_enabled')) {
                if ($vehicule->oil_reminders_enabled) {
                    $vehicule->oil_reminders_consented_at = now();
                    $vehicule->oil_reminders_withdrawn_at = null;
                } elseif ($vehicule->oil_reminders_consented_at) {
                    $vehicule->oil_reminders_withdrawn_at = now();
                }
            }

            if ($vehicule->isDirty(['oil_last_change_date', 'oil_last_change_km', 'oil_interval_km', 'oil_interval_months'])) {
                $vehicule->oil_reminder_sent_at = null;
            }
        });
    }

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'mileage' => 'integer',
            'oil_last_change_date' => 'date',
            'oil_last_change_km' => 'integer',
            'oil_interval_km' => 'integer',
            'oil_interval_months' => 'integer',
            'oil_reminders_enabled' => 'boolean',
            'oil_reminders_consented_at' => 'datetime',
            'oil_reminders_withdrawn_at' => 'datetime',
            'oil_reminder_sent_at' => 'datetime',
            'tire_season' => SaisonPneus::class,
            'tires_on_rims' => 'boolean',
        ];
    }

    /** @return BelongsTo<Client, $this> */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /** @return HasMany<Appointment, $this> */
    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    public function photos(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable')->latest('id');
    }

    /** « Toyota Corolla 2018 » */
    public function nom(): string
    {
        return trim($this->make.' '.$this->model.' '.($this->year ?? ''));
    }

    /** Prochaine vidange : kilométrage et date (modélisation § 4.3). */
    public function prochaineVidange(): array
    {
        return [
            'km' => $this->oil_last_change_km !== null ? $this->oil_last_change_km + $this->oil_interval_km : null,
            'date' => $this->oil_last_change_date?->copy()->addMonthsNoOverflow($this->oil_interval_months),
        ];
    }

    /**
     * Entretien requis : seuil dépassé ; bientôt dû : moins de 1 000 km ou moins de 30 jours ; à jour : le reste ;
     * à renseigner : aucune donnée (règles de juin, modélisation § 4.3).
     */
    public function etatVidange(?CarbonInterface $aujourdhui = null): EtatVidange
    {
        $aujourdhui = ($aujourdhui ?? today())->copy()->startOfDay();
        ['km' => $km, 'date' => $date] = $this->prochaineVidange();

        if ($km === null && $date === null) {
            return EtatVidange::ARenseigner;
        }

        $kmRestants = $km !== null && $this->mileage !== null ? $km - $this->mileage : null;
        $joursRestants = $date !== null ? (int) $aujourdhui->diffInDays($date, false) : null;

        if (($kmRestants !== null && $kmRestants <= 0) || ($joursRestants !== null && $joursRestants <= 0)) {
            return EtatVidange::Requis;
        }

        if (($kmRestants !== null && $kmRestants < 1000) || ($joursRestants !== null && $joursRestants < 30)) {
            return EtatVidange::BientotDu;
        }

        return EtatVidange::AJour;
    }
}
