<?php

namespace App\Http\Requests\Client;

use App\Enums\SaisonPneus;
use App\Models\Vehicle;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Véhicule saisi par le client (cahier M5, règles de juin) : kilométrage obligatoire, année et plaque facultatives
 * (année 1900-2050), dernier kilométrage de vidange ≤ kilométrage actuel.
 */
class VehiculeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('client') !== null;
    }

    protected function prepareForValidation(): void
    {
        $texte = fn ($v) => is_string($v) ? (trim(preg_replace('/\s+/u', ' ', $v)) ?: null) : null;
        $nombre = fn ($v) => is_string($v) && trim($v) !== '' ? preg_replace('/[\s\x{00A0}\x{202F}]+/u', '', $v) : (is_int($v) ? (string) $v : null);

        $plaque = is_string($this->input('plate')) ? strtoupper(preg_replace('/\s+/', ' ', trim($this->input('plate')))) : null;
        $pneus = is_string($this->input('tire_size')) ? strtoupper(preg_replace('/[\s\/]+/', '', $this->input('tire_size'))) : null;
        if ($pneus && preg_match('/^(\d{3})(\d{2})R?(\d{2})$/', $pneus, $p)) {
            $pneus = $p[1].'/'.$p[2].'R'.$p[3]; // « 225 65 17 » → « 225/65R17 »
        }

        $intervalle = $this->input('oil_interval_choix') === 'libre' ? $nombre($this->input('oil_interval_libre')) : $this->input('oil_interval_choix');

        $this->merge([
            'make' => $texte($this->input('make')),
            'model' => $texte($this->input('model')),
            'year' => $nombre($this->input('year')),
            'plate' => $plaque ?: null,
            'vin' => is_string($this->input('vin')) ? (strtoupper(preg_replace('/\s+/', '', $this->input('vin'))) ?: null) : null,
            'mileage' => $nombre($this->input('mileage')),
            'oil_last_change_km' => $nombre($this->input('oil_last_change_km')),
            'oil_last_change_date' => $this->input('oil_last_change_date') ?: null,
            'oil_interval_km' => $intervalle,
            'tire_size' => $pneus ?: null,
            'tire_season' => $this->input('tire_season') ?: null,
            'tires_on_rims' => in_array($this->input('tires_on_rims'), ['0', '1'], true) ? $this->input('tires_on_rims') : null,
            'notes' => is_string($this->input('notes')) ? (trim($this->input('notes')) ?: null) : null,
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'make' => ['required', 'string', 'max:60'],
            'model' => ['required', 'string', 'max:60'],
            'year' => ['nullable', 'integer', 'between:1900,2050'],
            'plate' => ['nullable', 'string', 'regex:/^[A-Z0-9]{2,4} ?[A-Z0-9]{2,4}$/', 'max:9'],
            'vin' => ['nullable', 'string', 'regex:/^[A-HJ-NPR-Z0-9]{17}$/'],
            'mileage' => ['required', 'integer', 'between:0,2000000'],
            'oil_last_change_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'oil_last_change_km' => ['nullable', 'integer', 'between:0,2000000'],
            'oil_interval_km' => ['required', 'integer', 'between:1000,50000'],
            'oil_interval_months' => ['required', 'integer', 'between:1,24'],
            'oil_reminders_enabled' => ['required', 'boolean'],
            'tire_size' => ['nullable', 'string', 'regex:/^\d{3}\/\d{2}R\d{2}$/'],
            'tire_season' => ['nullable', Rule::enum(SaisonPneus::class)],
            'tires_on_rims' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if (! $validator->errors()->hasAny(['oil_last_change_km', 'mileage'])
                && $this->input('oil_last_change_km') !== null
                && (int) $this->input('oil_last_change_km') > (int) $this->input('mileage')) {
                $validator->errors()->add('oil_last_change_km', 'Le kilométrage de la dernière vidange ne peut pas dépasser le kilométrage actuel.');
            }
        }];
    }

    /** @return array<string, mixed> */
    public function donnees(): array
    {
        $v = $this->validated();
        foreach (['year', 'mileage', 'oil_last_change_km', 'oil_interval_km', 'oil_interval_months'] as $champ) {
            $v[$champ] = $v[$champ] === null ? null : (int) $v[$champ];
        }
        $v['oil_reminders_enabled'] = (bool) $v['oil_reminders_enabled'];
        $v['tires_on_rims'] = $v['tires_on_rims'] === null ? null : (bool) $v['tires_on_rims'];

        return $v;
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'make' => 'marque', 'model' => 'modèle', 'year' => 'année', 'plate' => 'plaque', 'vin' => 'NIV',
            'mileage' => 'kilométrage', 'oil_last_change_date' => 'date de la dernière vidange',
            'oil_last_change_km' => 'kilométrage de la dernière vidange', 'oil_interval_km' => 'intervalle en kilomètres',
            'oil_interval_months' => 'intervalle en mois', 'tire_size' => 'dimension des pneus', 'tire_season' => 'type de pneus',
            'notes' => 'notes',
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'plate.regex' => 'La plaque ressemble à « ABC 123 » ou « 123 ABC ».',
            'vin.regex' => 'Le NIV compte 17 caractères, sans les lettres I, O et Q.',
            'tire_size.regex' => 'La dimension ressemble à 225/65R17 (elle est écrite sur le flanc du pneu).',
            'year.between' => 'L\'année doit être entre 1900 et 2050.',
            'oil_last_change_date.before_or_equal' => 'La dernière vidange ne peut pas être dans le futur.',
        ];
    }

    /** Intervalle à proposer dans la liste (un nombre hors liste = « libre »). */
    public static function choixIntervalle(?Vehicle $vehicule): string
    {
        $km = $vehicule?->oil_interval_km ?? 8000;

        return in_array($km, Vehicle::INTERVALLES_KM, true) ? (string) $km : 'libre';
    }
}
