<?php

namespace App\Models;

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\Concerns\AReferencePublique;
use App\Notifications\Garage\ReinitialisationMotDePasseGarage;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Personnel du garage (garde « garage ») : le propriétaire et ses employés.
 * Référence publique EMP-XXXXXX dans les adresses ; un employé est INVITÉ par le propriétaire
 * (`invited_at`) et a REJOINT quand il a choisi son mot de passe (`joined_at`).
 */
#[Fillable(['name', 'email', 'password', 'role', 'is_active', 'receives_emails'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use AReferencePublique, HasFactory, Notifiable;

    protected const PREFIXE_REFERENCE = 'EMP';

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'deactivated_at' => 'datetime',
            'invited_at' => 'datetime',
            'joined_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
            'notify_by_email' => 'boolean',
            'is_active' => 'boolean',
            'receives_emails' => 'boolean',
        ];
    }

    /** @return HasMany<UserPermission, $this> */
    public function droits(): HasMany
    {
        return $this->hasMany(UserPermission::class);
    }

    public function estProprietaire(): bool
    {
        return $this->role === Role::Proprietaire;
    }

    /**
     * Le propriétaire a tous les droits ; un employé seulement ceux que le propriétaire a cochés.
     */
    public function aLeDroit(Permission $permission): bool
    {
        if (! $this->is_active) {
            return false;
        }

        if ($this->estProprietaire()) {
            return true;
        }

        return $this->droits->contains(fn (UserPermission $droit) => $droit->permission === $permission);
    }

    /** @return list<Permission> */
    public function droitsAccordes(): array
    {
        if ($this->estProprietaire()) {
            return Permission::cases();
        }

        return array_values(array_filter(
            Permission::cases(),
            fn (Permission $permission) => $this->aLeDroit($permission),
        ));
    }

    /**
     * Les droits cochés pour cet employé, qu'il soit actif ou non (formulaire, liste de l'équipe).
     * Pour savoir s'il PEUT agir, utiliser aLeDroit() (un compte désactivé ne peut rien).
     *
     * @return list<Permission>
     */
    public function droitsCoches(): array
    {
        $valeurs = $this->droits->map(fn (UserPermission $d) => $d->permission)->all();

        return array_values(array_filter(Permission::cases(), fn (Permission $p) => in_array($p, $valeurs, true)));
    }

    /** @param  list<Permission>  $permissions */
    public function accorderDroits(array $permissions): void
    {
        foreach ($permissions as $permission) {
            $this->droits()->firstOrCreate(['permission' => $permission->value]);
        }

        $this->unsetRelation('droits');
    }

    /**
     * Remplace les droits de l'employé par ceux cochés ; renvoie [ajoutés, retirés] pour le journal.
     *
     * @param  list<Permission>  $permissions
     * @return array{0: list<string>, 1: list<string>}
     */
    public function synchroniserDroits(array $permissions): array
    {
        $avant = $this->droits()->pluck('permission')->map(fn ($p) => $p instanceof Permission ? $p->value : (string) $p)->all();
        $apres = array_map(fn (Permission $p) => $p->value, $permissions);

        $retires = array_values(array_diff($avant, $apres));
        $ajoutes = array_values(array_diff($apres, $avant));

        if ($retires) {
            $this->droits()->whereIn('permission', $retires)->delete();
        }

        foreach ($ajoutes as $valeur) {
            $this->droits()->create(['permission' => $valeur]);
        }

        $this->unsetRelation('droits');

        return [$ajoutes, $retires];
    }

    public function aRejoint(): bool
    {
        return $this->joined_at !== null;
    }

    /** « Actif », « Invitation envoyée » ou « Désactivé », pour la liste des employés. */
    public function etat(): string
    {
        return match (true) {
            ! $this->is_active => 'Désactivé',
            ! $this->aRejoint() => 'Invitation envoyée',
            default => 'Actif',
        };
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new ReinitialisationMotDePasseGarage($token));
    }

    public function prenom(): string
    {
        return explode(' ', trim($this->name))[0] ?: $this->name;
    }
}
