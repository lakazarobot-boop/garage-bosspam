<?php

namespace App\Models;

use App\Models\Concerns\AReferencePublique;
use App\Support\Format;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Période bloquée (cahier M10) : vacances, journée pleine, rendez-vous pris hors du site.
 * La fin est EXCLUE : une journée entière va de 0 h à 0 h le lendemain. Référence publique FER-…
 */
#[Fillable(['starts_at', 'ends_at', 'reason', 'created_by_user_id'])]
class BlockedPeriod extends Model
{
    use AReferencePublique;

    protected const PREFIXE_REFERENCE = 'FER';

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /** Pas encore terminée (en cours ou à venir). */
    public function scopeAVenir(Builder $requete): void
    {
        $requete->where('ends_at', '>', now());
    }

    public function estJourneesEntieres(): bool
    {
        return $this->starts_at->isStartOfDay() && $this->ends_at->isStartOfDay();
    }

    /** Dernier jour bloqué (la fin étant exclue). */
    public function dernierJour(): CarbonInterface
    {
        return $this->estJourneesEntieres() ? $this->ends_at->copy()->subDay() : $this->starts_at->copy();
    }

    /** « Mardi 22 décembre 2026, toute la journée » ; « Du … au … inclus » ; « Mardi 22 décembre 2026, de 13 h à 17 h ». */
    public function libelle(): string
    {
        if (! $this->estJourneesEntieres() && ! $this->ends_at->isSameDay($this->starts_at)) {
            return 'Du '.Format::date($this->starts_at).', '.Format::heureCourte($this->starts_at->format('H:i'))
                .', au '.Format::date($this->ends_at).', '.Format::heureCourte($this->ends_at->format('H:i'));
        }

        if (! $this->estJourneesEntieres()) {
            return ucfirst(Format::date($this->starts_at)).', de '.Format::heureCourte($this->starts_at->format('H:i'))
                .' à '.Format::heureCourte($this->ends_at->format('H:i'));
        }

        $dernier = $this->dernierJour();

        return $dernier->isSameDay($this->starts_at)
            ? ucfirst(Format::date($this->starts_at)).', toute la journée'
            : 'Du '.Format::date($this->starts_at).' au '.Format::date($dernier).' inclus';
    }
}
