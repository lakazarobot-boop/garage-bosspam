<?php

namespace App\Models;

use App\Enums\StatutClient;
use App\Models\Concerns\AReferencePublique;
use App\Notifications\Client\CourrielRemplace;
use App\Notifications\Client\ReinitialisationMotDePasseClient;
use App\Support\CodeAcces;
use App\Support\Porte;
use Database\Factories\ClientFactory;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

use function Illuminate\Support\defer;

/**
 * Client du garage (garde « client »). Compte ouvert par le garage seulement (D19),
 * activé par le client avec son code unique (D4, D16).
 */
#[Fillable([
    'first_name', 'last_name', 'email', 'phone', 'address_line', 'city', 'postal_code',
    'contact_preference', 'internal_notes', 'status', 'source', 'created_by_user_id',
])]
#[Hidden(['password', 'remember_token', 'access_code_hash', 'access_code_encrypted', 'internal_notes'])]
class Client extends Authenticatable
{
    /** @use HasFactory<ClientFactory> */
    use AReferencePublique, HasFactory, Notifiable, SoftDeletes;

    protected const PREFIXE_REFERENCE = 'CL';

    /** Un code non utilisé depuis plus longtemps est signalé au garage pour relancer (modélisation § 4.4). */
    public const JOURS_AVANT_RELANCE = 30;

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'status' => StatutClient::class,
            'access_code_generated_at' => 'datetime',
            'activated_at' => 'datetime',
            'privacy_consent_at' => 'datetime',
            'last_login_at' => 'datetime',
            'last_activity_at' => 'datetime',
            'retention_notice_sent_at' => 'datetime',
            'deletion_requested_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function creePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /** @return HasMany<Vehicle, $this> */
    public function vehicles(): HasMany
    {
        return $this->hasMany(Vehicle::class)->orderBy('make')->orderBy('model');
    }

    /** @return HasMany<Appointment, $this> */
    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    /** @return HasMany<ServiceRequest, $this> */
    public function demandes(): HasMany
    {
        return $this->hasMany(ServiceRequest::class);
    }

    public function nomComplet(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }

    public function estActif(): bool
    {
        return $this->status === StatutClient::Actif;
    }

    public function estInvite(): bool
    {
        return $this->status === StatutClient::Invite;
    }

    /*
    |--------------------------------------------------------------------------
    | Code d'activation (modélisation § 4.4)
    |--------------------------------------------------------------------------
    */

    /**
     * Crée un nouveau code (l'ancien cesse aussitôt de fonctionner) et le renvoie en clair,
     * une seule fois ; la base n'en garde que l'empreinte et une copie chiffrée.
     */
    public function attribuerCodeAcces(): string
    {
        do {
            $code = CodeAcces::generer();
            $empreinte = CodeAcces::empreinte((string) CodeAcces::normaliser($code));
        } while (static::withTrashed()->where('access_code_hash', $empreinte)->exists());

        $this->forceFill([
            'access_code_hash' => $empreinte,
            'access_code_encrypted' => Crypt::encryptString($code),
            'access_code_generated_at' => now(),
        ])->save();

        return $code;
    }

    /** Le code en clair, pour que le garage puisse le réafficher ; null s'il a servi ou s'il est illisible. */
    public function codeAcces(): ?string
    {
        if (! $this->access_code_encrypted) {
            return null;
        }

        try {
            return Crypt::decryptString($this->access_code_encrypted);
        } catch (DecryptException) {
            return null; // clé de l'application changée : il faut régénérer le code
        }
    }

    public function aUnCodeAcces(): bool
    {
        return $this->access_code_hash !== null;
    }

    public function codeARelancer(): bool
    {
        return $this->estInvite()
            && $this->access_code_generated_at?->lt(now()->subDays(self::JOURS_AVANT_RELANCE));
    }

    /** Seuls les comptes en attente d'activation répondent à un code ; un compte désactivé, jamais. */
    public function scopeParCodeAcces(Builder $requete, string $codeNormalise): void
    {
        $requete->where('access_code_hash', CodeAcces::empreinte($codeNormalise))
            ->where('status', StatutClient::Invite->value);
    }

    /*
    |--------------------------------------------------------------------------
    | Divers
    |--------------------------------------------------------------------------
    */

    /** « jean.tremblay@gmail.com » → « j•••@g•••.com » (activation, modélisation § 4.4). */
    public function courrielMasque(): string
    {
        [$local, $domaine] = array_pad(explode('@', (string) $this->email, 2), 2, '');
        $point = strrpos($domaine, '.');
        $nomDomaine = $point === false ? $domaine : substr($domaine, 0, $point);
        $extension = $point === false ? '' : substr($domaine, $point);

        return mb_substr($local, 0, 1).'•••@'.mb_substr($nomDomaine, 0, 1).'•••'.$extension;
    }

    /** Le compte a déjà été activé par son titulaire (son courriel ne change plus sans précaution). */
    public function aEteActive(): bool
    {
        return $this->activated_at !== null;
    }

    /**
     * Avertit l'ANCIENNE adresse que le courriel du compte a changé (décision du créateur, 2026-11-16).
     * Le courriel part après la réponse ; un échec d'envoi est journalisé sans l'adresse.
     */
    public function avertirAncienneAdresse(string $ancienne): void
    {
        $prenom = $this->first_name;
        $masquee = $this->courrielMasque();
        $ref = $this->ref;

        defer(function () use ($ancienne, $prenom, $masquee, $ref) {
            try {
                Notification::route('mail', $ancienne)->notify(new CourrielRemplace($prenom, $masquee));
            } catch (Throwable $erreur) {
                Log::error('Avis de changement de courriel non parti', ['client' => $ref, 'erreur' => Porte::sansCourriel($erreur->getMessage())]);
            }
        });
    }

    /**
     * Le client a-t-il atteint le plafond de rendez-vous à venir pris EN LIGNE (décision du créateur, 2026-11-17 :
     * 3 au plus, réglable) ? Comptent ceux qui retiennent un créneau et ne sont pas commencés, même pris par le garage.
     */
    public function plafondAtteint(): bool
    {
        return $this->appointments()->aVenir()->count() >= (int) reglage('rdv.plafond_a_venir');
    }

    /** Peut répondre en ligne à une autre date proposée : compte activé, ni désactivé ni à la corbeille. */
    public function peutRepondreEnLigne(): bool
    {
        return $this->status === StatutClient::Actif && ! $this->trashed();
    }

    /** Toute activité remet à zéro le compteur de conservation (cahier § 7.1, modélisation § 2.5). */
    public function noterActivite(): void
    {
        $this->forceFill(['last_activity_at' => now(), 'retention_notice_sent_at' => null])->saveQuietly();
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new ReinitialisationMotDePasseClient($token));
    }

    /** Recherche du garage : chaque mot doit se retrouver dans le nom, le courriel ou le téléphone. */
    public function scopeRecherche(Builder $requete, ?string $texte): void
    {
        foreach (preg_split('/\s+/u', trim((string) $texte), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $mot) {
            $chiffres = preg_replace('/\D+/', '', $mot);

            $requete->where(function (Builder $ou) use ($mot, $chiffres) {
                $motif = '%'.addcslashes($mot, '%_\\').'%';
                $ou->where('first_name', 'like', $motif)
                    ->orWhere('last_name', 'like', $motif)
                    ->orWhere('email', 'like', $motif)
                    ->orWhere('ref', 'like', $motif)
                    // Plaque (cahier M3) : « abc123 » trouve « ABC 123 ».
                    ->orWhereHas('vehicles', fn (Builder $v) => $v->whereRaw("REPLACE(plate, ' ', '') LIKE ?", ['%'.addcslashes(strtoupper(str_replace(' ', '', $mot)), '%_\\').'%']));

                if (strlen($chiffres) >= 3) {
                    $ou->orWhereRaw("REGEXP_REPLACE(phone, '[^0-9]', '') LIKE ?", ['%'.$chiffres.'%']);
                }
            });
        }
    }
}
