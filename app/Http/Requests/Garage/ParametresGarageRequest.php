<?php

namespace App\Http\Requests\Garage;

use Illuminate\Foundation\Http\FormRequest;

/** Coordonnées du garage et responsable de la protection des renseignements personnels (cahier M10, Loi 25). */
class ParametresGarageRequest extends FormRequest
{
    /** Réglage → libellé (journal : noms des champs seulement, jamais les valeurs de cette section). */
    public const LIBELLES = [
        'garage.nom' => 'nom affiché',
        'garage.nom_legal' => 'nom légal',
        'garage.telephone' => 'téléphone',
        'garage.courriel' => 'courriel',
        'garage.zone' => 'zone desservie',
        'confidentialite.responsable_nom' => 'responsable de la protection des renseignements',
        'confidentialite.responsable_courriel' => 'courriel du responsable',
    ];

    public function authorize(): bool
    {
        return $this->user('garage')?->can('parametres') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $nettoyer = fn ($valeur) => is_string($valeur) ? (trim(preg_replace('/\s+/u', ' ', $valeur)) ?: null) : null;
        $courriel = fn ($valeur) => is_string($valeur) ? (mb_strtolower(trim($valeur)) ?: null) : null;

        $this->merge([
            'nom' => $nettoyer($this->input('nom')),
            'nom_legal' => $nettoyer($this->input('nom_legal')),
            'telephone' => ClientRequest::normaliserTelephone($this->input('telephone')),
            'courriel' => $courriel($this->input('courriel')),
            'zone' => $nettoyer($this->input('zone')),
            'responsable_nom' => $nettoyer($this->input('responsable_nom')),
            'responsable_courriel' => $courriel($this->input('responsable_courriel')),
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'nom' => ['required', 'string', 'max:60'],
            'nom_legal' => ['required', 'string', 'max:80'],
            'telephone' => ['required', 'string', 'regex:/^\d{3}-\d{3}-\d{4}$/'],
            'courriel' => ['required', 'string', 'email:rfc', 'max:190'],
            'zone' => ['required', 'string', 'max:60'],
            'responsable_nom' => ['nullable', 'string', 'max:80'],
            'responsable_courriel' => ['nullable', 'string', 'email:rfc', 'max:190'],
        ];
    }

    /** @return array<string, mixed> */
    public function reglages(): array
    {
        $v = $this->validated();

        return [
            'garage.nom' => $v['nom'],
            'garage.nom_legal' => $v['nom_legal'],
            'garage.telephone' => $v['telephone'],
            'garage.courriel' => $v['courriel'],
            'garage.zone' => $v['zone'],
            'confidentialite.responsable_nom' => $v['responsable_nom'],
            'confidentialite.responsable_courriel' => $v['responsable_courriel'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'nom' => 'nom affiché', 'nom_legal' => 'nom légal', 'telephone' => 'téléphone', 'courriel' => 'courriel',
            'zone' => 'zone desservie', 'responsable_nom' => 'nom du responsable', 'responsable_courriel' => 'courriel du responsable',
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['telephone.regex' => 'Le téléphone doit compter 10 chiffres, par exemple 438-935-6470.'];
    }
}
