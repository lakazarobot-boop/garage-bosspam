<?php

namespace App\Models;

use App\Enums\ModeConfirmation;
use App\Enums\TypePrix;
use App\Support\Format;
use Carbon\CarbonInterface;
use Database\Factories\ServiceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Un service du garage (cahier M9). Jamais supprimé : on le DÉSACTIVE, pour que les rendez-vous passés
 * gardent leur service. Prix, durée et confirmation se règlent dans le tableau de bord (D20) ;
 * un rendez-vous COPIE ces valeurs à la réservation (modélisation § 2.3).
 */
#[Fillable(['name', 'description', 'duration_minutes', 'buffer_minutes', 'price_type', 'price_cents', 'show_price',
    'approval_mode', 'suspended_until', 'suspension_message'])]
class Service extends Model
{
    /** @use HasFactory<ServiceFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'duration_minutes' => 'integer',
            'buffer_minutes' => 'integer',
            'price_type' => TypePrix::class,
            'price_cents' => 'integer',
            'show_price' => 'boolean',
            'approval_mode' => ModeConfirmation::class,
            'is_active' => 'boolean',
            'suspended_until' => 'date',
            'sort_order' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Service $service): void {
            $service->slug ??= self::slugUnique($service->name);
            $service->sort_order = $service->sort_order ?: (int) static::query()->max('sort_order') + 1;
        });
    }

    /** « Changement d'huile » → « changement-d-huile » ; « -2 », « -3 »… si déjà pris. Fixé à la création. */
    public static function slugUnique(string $nom): string
    {
        $base = Str::limit(Str::slug(str_replace(["'", '’'], '-', $nom)), 80, '') ?: 'service';
        $slug = $base;

        for ($i = 2; static::query()->where('slug', $slug)->exists(); $i++) {
            $slug = $base.'-'.$i;
        }

        return $slug;
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /** @param  Builder<Service>  $requete */
    public function scopeOrdonnes(Builder $requete): void
    {
        $requete->orderBy('sort_order')->orderBy('id');
    }

    /** Services proposés aux clients ce jour-là : actifs et non suspendus (cahier M6, étape 1 du parcours). */
    public function scopeOfferts(Builder $requete, ?CarbonInterface $jour = null): void
    {
        $requete->where('is_active', true)->where(fn (Builder $q) => $q
            ->whereNull('suspended_until')
            ->orWhereDate('suspended_until', '<', ($jour ?? today())->toDateString()));
    }

    /** Suspendu ce jour-là (la date de fin de suspension est INCLUSE). */
    public function estSuspendu(?CarbonInterface $jour = null): bool
    {
        return $this->suspended_until !== null && $this->suspended_until->gte(($jour ?? today())->copy()->startOfDay());
    }

    public function estOffert(): bool
    {
        return $this->is_active && ! $this->estSuspendu();
    }

    /** Montant qui entre dans l'estimation du client : null s'il n'est pas affiché ou s'il n'y en a pas. */
    public function montantAffiche(): ?int
    {
        return $this->show_price && $this->price_type->demandeUnMontant() ? $this->price_cents : null;
    }

    /**
     * Ce que voit le client : « 60,00 $ », « À partir de 80,00 $ », « Sur soumission », ou null si le garage
     * a choisi de ne pas afficher le prix. « avant taxes » quand le garage perçoit la TPS et la TVQ.
     */
    public function prixPourClient(): ?string
    {
        if (! $this->show_price) {
            return null;
        }

        if (! $this->price_type->demandeUnMontant() || $this->price_cents === null) {
            return 'Sur soumission';
        }

        $prix = Format::montant($this->price_cents).(reglage('taxes.actives') ? ' avant taxes' : '');

        return $this->price_type === TypePrix::APartirDe ? 'À partir de '.$prix : $prix;
    }

    /** Ce que voit le garage dans sa liste, même quand le prix n'est pas montré aux clients. */
    public function prixInterne(): string
    {
        return match (true) {
            ! $this->price_type->demandeUnMontant() => 'Sur soumission',
            $this->price_cents === null => 'Montant à saisir',
            $this->price_type === TypePrix::APartirDe => 'À partir de '.Format::montant($this->price_cents),
            default => Format::montant($this->price_cents),
        };
    }
}
