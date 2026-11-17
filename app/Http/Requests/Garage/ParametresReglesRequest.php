<?php

namespace App\Http\Requests\Garage;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Règles des rendez-vous (cahier M10) : 48 h (D8), préavis, horizon de 60 jours, pas de 30 min, plafond de 3 (2026-11-17). */
class ParametresReglesRequest extends FormRequest
{
    public const LIBELLES = [
        'rdv.delai_modification_heures' => 'délai de modification par le client',
        'rdv.preavis_minimal_heures' => 'préavis minimal',
        'rdv.horizon_jours' => 'horizon de réservation',
        'rdv.pas_minutes' => 'pas des créneaux',
        'rdv.plafond_a_venir' => 'rendez-vous à venir par client',
        'rappels.heure_veille' => 'heure du rappel de la veille',
    ];

    public const PAS = [15, 30, 60];

    public function authorize(): bool
    {
        return $this->user('garage')?->can('parametres') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'delai_modification_heures' => ['required', 'integer', 'between:0,168'],
            'preavis_minimal_heures' => ['required', 'integer', 'between:0,168'],
            'horizon_jours' => ['required', 'integer', 'between:7,365'],
            'pas_minutes' => ['required', 'integer', Rule::in(self::PAS)],
            'plafond_a_venir' => ['required', 'integer', 'between:1,10'],
            // Étape 6 : envoyé par le formulaire ; absent d'un vieil envoi, la valeur réglée reste.
            'heure_rappel' => ['sometimes', 'required', 'date_format:H:i', 'after_or_equal:07:00', 'before_or_equal:21:00'],
        ];
    }

    /** Un préavis aussi long que l'horizon ne laisserait aucun jour réservable (revue Pat, étape 2). */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->hasAny(['preavis_minimal_heures', 'horizon_jours'])) {
                return;
            }

            if ((int) $this->input('preavis_minimal_heures') >= ((int) $this->input('horizon_jours') - 1) * 24) {
                $validator->errors()->add('preavis_minimal_heures', 'Avec ce préavis, il ne resterait presque aucun jour réservable : raccourcissez-le ou allongez l\'horizon.');
            }
        }];
    }

    /** @return array<string, int> */
    public function reglages(): array
    {
        $v = $this->validated();

        return [
            'rdv.delai_modification_heures' => (int) $v['delai_modification_heures'],
            'rdv.preavis_minimal_heures' => (int) $v['preavis_minimal_heures'],
            'rdv.horizon_jours' => (int) $v['horizon_jours'],
            'rdv.pas_minutes' => (int) $v['pas_minutes'],
            'rdv.plafond_a_venir' => (int) $v['plafond_a_venir'],
        ] + (isset($v['heure_rappel']) ? ['rappels.heure_veille' => $v['heure_rappel']] : []);
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'delai_modification_heures' => 'délai de modification',
            'preavis_minimal_heures' => 'préavis minimal',
            'horizon_jours' => 'horizon de réservation',
            'pas_minutes' => 'pas des créneaux',
            'plafond_a_venir' => 'rendez-vous à venir par client',
            'heure_rappel' => 'heure du rappel de la veille',
        ];
    }
}
