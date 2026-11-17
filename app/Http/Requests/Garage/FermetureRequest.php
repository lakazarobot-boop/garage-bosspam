<?php

namespace App\Http\Requests\Garage;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Bloquer une période (cahier M10) : des journées entières (vacances, journée pleine) ou une plage
 * d'heures un jour donné. Droit « Paramètres » ou « Calendrier ». La fin est stockée EXCLUE.
 */
class FermetureRequest extends FormRequest
{
    private ?Carbon $debut = null;

    private ?Carbon $fin = null;

    public function authorize(): bool
    {
        return $this->user('garage')?->can('fermetures') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'reason' => is_string($this->input('reason')) ? (trim(preg_replace('/\s+/u', ' ', $this->input('reason'))) ?: null) : null,
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in(['jours', 'plage'])],
            // Seuls les champs de l'option choisie sont validés : les autres sont masqués à l'écran (revue Pat, étape 2).
            'date_debut' => ['exclude_unless:type,jours', 'required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'date_fin' => ['exclude_unless:type,jours', 'required', 'date_format:Y-m-d', 'after_or_equal:date_debut'],
            'date' => ['exclude_unless:type,plage', 'required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'heure_debut' => ['exclude_unless:type,plage', 'required', 'date_format:H:i'],
            'heure_fin' => ['exclude_unless:type,plage', 'required', 'date_format:H:i', 'after:heure_debut'],
            'reason' => ['required', 'string', 'max:120'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            if ($this->input('type') === 'jours') {
                $this->debut = Carbon::parse($this->input('date_debut'))->startOfDay();
                $this->fin = Carbon::parse($this->input('date_fin'))->startOfDay()->addDay();

                if ($this->debut->diffInDays($this->fin) > 366) {
                    $validator->errors()->add('date_fin', 'Bloquez au plus un an à la fois.');
                }

                return;
            }

            $this->debut = Carbon::parse($this->input('date').' '.$this->input('heure_debut'));
            $this->fin = Carbon::parse($this->input('date').' '.$this->input('heure_fin'));

            if ($this->fin->lte(now())) {
                $validator->errors()->add('heure_fin', 'Cette plage est déjà passée.');
            }
        }];
    }

    /** @return array{starts_at: Carbon, ends_at: Carbon, reason: string} */
    public function periode(): array
    {
        return ['starts_at' => $this->debut, 'ends_at' => $this->fin, 'reason' => $this->validated('reason')];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'date_debut' => 'premier jour', 'date_fin' => 'dernier jour', 'date' => 'jour',
            'heure_debut' => 'heure de début', 'heure_fin' => 'heure de fin', 'reason' => 'motif',
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'date_debut.after_or_equal' => 'Le premier jour ne peut pas être dans le passé.',
            'date.after_or_equal' => 'Ce jour est déjà passé.',
            'date_fin.after_or_equal' => 'Le dernier jour doit être le même que le premier, ou après.',
            'heure_fin.after' => 'L\'heure de fin doit venir après l\'heure de début.',
        ];
    }
}
