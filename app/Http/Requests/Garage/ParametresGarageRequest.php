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
        'garage.adresse_postale' => 'adresse postale',
        'confidentialite.responsable_nom' => 'responsable de la protection des renseignements',
        'confidentialite.responsable_courriel' => 'courriel du responsable',
    ];

    /** Lettres, chiffres, espaces et ' ’ - & . , seulement : ni crochet, ni parenthèse, ni signe de mise en forme. */
    private const TEXTE_SUR = '/^[\pL\pN][\pL\pN \'’&.,\-]*$/u';

    /** Adresse postale : comme le texte sûr, plus # et / (« C.P. 1234 », « 12/3, rue … »). */
    private const ADRESSE_SURE = '/^[\pL\pN][\pL\pN \'’&.,\-#\/]*$/u';

    /** « pirate.example » : un point suivi d'une lettre, comme dans une adresse web. */
    private const ADRESSE_WEB = '/\.\pL/u';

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
            'adresse_postale' => $nettoyer($this->input('adresse_postale')),
            'responsable_nom' => $nettoyer($this->input('responsable_nom')),
            'responsable_courriel' => $courriel($this->input('responsable_courriel')),
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            // Jeu de caractères sûr (revue Pat, étape 2) : ces valeurs entrent dans chaque courriel du garage.
            'nom' => ['required', 'string', 'max:60', 'regex:'.self::TEXTE_SUR, 'not_regex:'.self::ADRESSE_WEB],
            'nom_legal' => ['required', 'string', 'max:80', 'regex:'.self::TEXTE_SUR, 'not_regex:'.self::ADRESSE_WEB],
            'telephone' => ['required', 'string', 'regex:/^\d{3}-\d{3}-\d{4}$/'],
            'courriel' => ['required', 'string', 'email:rfc', 'max:190'],
            'zone' => ['required', 'string', 'max:60', 'regex:'.self::TEXTE_SUR, 'not_regex:'.self::ADRESSE_WEB],
            'adresse_postale' => ['nullable', 'string', 'max:160', 'regex:'.self::ADRESSE_SURE, 'not_regex:/(www|https?)\s*\./iu'],
            'responsable_nom' => ['nullable', 'string', 'max:80', 'regex:'.self::TEXTE_SUR],
            'responsable_courriel' => ['nullable', 'string', 'email:rfc', 'max:190'],
        ];
    }

    /**
     * Le responsable de la protection des renseignements est désigné par la plus haute autorité de l'entreprise
     * (loi sur le secteur privé, art. 3.1) : seul le propriétaire le change. Pour un employé, ces champs sont
     * ignorés (revue Pat, étape 2).
     *
     * @return array<string, mixed>
     */
    public function reglages(): array
    {
        $v = $this->validated();
        $reglages = [
            'garage.nom' => $v['nom'],
            'garage.nom_legal' => $v['nom_legal'],
            'garage.telephone' => $v['telephone'],
            'garage.courriel' => $v['courriel'],
            'garage.zone' => $v['zone'],
            'garage.adresse_postale' => $v['adresse_postale'] ?? null,
        ];

        if ($this->user('garage')->estProprietaire()) {
            $reglages['confidentialite.responsable_nom'] = $v['responsable_nom'] ?? null;
            $reglages['confidentialite.responsable_courriel'] = $v['responsable_courriel'] ?? null;
        }

        return $reglages;
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'nom' => 'nom affiché', 'nom_legal' => 'nom légal', 'telephone' => 'téléphone', 'courriel' => 'courriel',
            'zone' => 'zone desservie', 'adresse_postale' => 'adresse postale', 'responsable_nom' => 'nom du responsable', 'responsable_courriel' => 'courriel du responsable',
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        $caracteres = 'Lettres, chiffres, espaces et \' - & . , seulement.';

        return [
            'telephone.regex' => 'Le téléphone doit compter 10 chiffres, par exemple 438-935-6470.',
            'nom.regex' => $caracteres, 'nom_legal.regex' => $caracteres, 'zone.regex' => $caracteres,
            'nom.not_regex' => 'Pas d\'adresse web dans le nom.', 'nom_legal.not_regex' => 'Pas d\'adresse web dans le nom.',
            'zone.not_regex' => 'Pas d\'adresse web dans la zone.', 'responsable_nom.regex' => $caracteres,
            'adresse_postale.regex' => 'Lettres, chiffres, espaces et \' - & . , # / seulement.', 'adresse_postale.not_regex' => 'Pas d\'adresse web dans l\'adresse postale.',
        ];
    }
}
