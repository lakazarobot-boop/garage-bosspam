<?php

namespace App\Http\Requests\Garage;

use App\Support\Format;
use App\Support\HeuresOuverture;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Heures d'ouverture (cahier M10) : pour chaque jour, ouvert ou fermé, une plage et, au besoin, une
 * deuxième après une pause. Heures au quart d'heure. Erreurs rattachées au jour concerné.
 *
 * Champs : jours[1..7][ouvert] (0/1), jours[n][plages][0|1][debut|fin] (« 08:00 »).
 */
class HeuresRequest extends FormRequest
{
    /** @var array<int, list<array{0: string, 1: string}>> */
    private array $parJour = [];

    public function authorize(): bool
    {
        return $this->user('garage')?->can('parametres') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'jours' => ['required', 'array:1,2,3,4,5,6,7'],
            'jours.*' => ['array'],
            'jours.*.ouvert' => ['nullable', 'boolean'],
            'jours.*.plages' => ['nullable', 'array', 'max:'.HeuresOuverture::PLAGES_PAR_JOUR],
            'jours.*.plages.*.debut' => ['nullable', 'string', 'max:8'],
            'jours.*.plages.*.fin' => ['nullable', 'string', 'max:8'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $parJour = [];

            foreach (HeuresOuverture::JOURS as $numero => $nom) {
                $jour = $this->input("jours.$numero", []);
                $parJour[$numero] = [];

                if (! filter_var($jour['ouvert'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                    continue;
                }

                $libelle = ucfirst($nom);
                $finPrecedente = null;

                foreach (array_values($jour['plages'] ?? []) as $rang => $plage) {
                    $debut = self::heure($plage['debut'] ?? null);
                    $fin = self::heure($plage['fin'] ?? null);
                    $vide = ($plage['debut'] ?? null) === null && ($plage['fin'] ?? null) === null;

                    if ($rang > 0 && $vide) {
                        continue; // deuxième plage laissée vide : pas de pause ce jour-là
                    }

                    $cle = "jours.$numero";

                    if ($debut === null || $fin === null) {
                        $validator->errors()->add($cle, $libelle.' : indiquez l\'heure d\'ouverture et de fermeture, au quart d\'heure (8:00, 8:15, 8:30…).');

                        continue 2;
                    }

                    if ($fin <= $debut) {
                        $validator->errors()->add($cle, $libelle.' : la fermeture ('.Format::heureCourte($fin).') doit venir après l\'ouverture ('.Format::heureCourte($debut).').');

                        continue 2;
                    }

                    if ($finPrecedente !== null && $debut <= $finPrecedente) {
                        $validator->errors()->add($cle, $libelle.' : la deuxième plage doit commencer après la fin de la première ('.Format::heureCourte($finPrecedente).').');

                        continue 2;
                    }

                    $parJour[$numero][] = [$debut, $fin];
                    $finPrecedente = $fin;
                }

                if ($parJour[$numero] === []) {
                    $validator->errors()->add("jours.$numero", $libelle.' : indiquez au moins une plage, ou décochez « ouvert ».');
                }
            }

            if ($validator->errors()->isEmpty() && array_filter($parJour) === []) {
                $validator->errors()->add('jours', 'Ouvrez au moins un jour : sinon, aucun client ne pourra réserver.');
            }

            $this->parJour = $parJour;
        }];
    }

    /** @return array<int, list<array{0: string, 1: string}>> */
    public function parJour(): array
    {
        return $this->parJour;
    }

    /** « 8:00 », « 08:00 », « 08:00:00 » → « 08:00 » si c'est une heure au quart d'heure, sinon null. */
    private static function heure(mixed $saisie): ?string
    {
        if (! is_string($saisie) || ! preg_match('/^(\d{1,2}):(\d{2})(?::00)?$/', trim($saisie), $p)) {
            return null;
        }

        [$h, $m] = [(int) $p[1], (int) $p[2]];

        if ($h > 23 || $m > 59 || $m % 15 !== 0) {
            return null;
        }

        return sprintf('%02d:%02d', $h, $m);
    }
}
