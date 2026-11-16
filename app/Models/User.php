<?php

namespace App\Models;

use App\Enums\Permission;
use App\Enums\Role;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Personnel du garage (garde « garage ») : le propriétaire et ses employés.
 */
#[Fillable(['name', 'email', 'password', 'role', 'is_active', 'receives_emails'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'deactivated_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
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

    /** @param  list<Permission>  $permissions */
    public function accorderDroits(array $permissions): void
    {
        foreach ($permissions as $permission) {
            $this->droits()->firstOrCreate(['permission' => $permission->value]);
        }

        $this->unsetRelation('droits');
    }

    public function prenom(): string
    {
        return explode(' ', trim($this->name))[0] ?: $this->name;
    }
}
