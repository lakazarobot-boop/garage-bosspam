<?php

namespace App\Http\Requests\Garage;

use App\Support\Format;
use App\Support\Montant;
use App\Support\Taux;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Frais de déplacement hors de l'île (D10) et taxes (D20) : interrupteur, taux, numéros d'inscription.
 * Montant en dollars → cents ; taux en pour cent → millièmes (9,975 → 9975).
 */
class ParametresFraisTaxesRequest extends FormRequest
{
    public const LIBELLES = [
        'deplacement.frais_hors_ile_cents' => 'frais hors de l\'île',
        'taxes.actives' => 'perception des taxes',
        'taxes.tps_taux' => 'taux de TPS',
        'taxes.tvq_taux' => 'taux de TVQ',
        'taxes.tps_numero' => 'numéro de TPS',
        'taxes.tvq_numero' => 'numéro de TVQ',
    ];

    private const FRAIS_MAX_CENTS = 50_000;

    public function authorize(): bool
    {
        return $this->user('garage')?->can('parametres') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $numero = fn ($valeur) => is_string($valeur) ? (strtoupper(preg_replace('/\s+/', '', $valeur)) ?: null) : null;

        $this->merge([
            'tps_numero' => $numero($this->input('tps_numero')),
            'tvq_numero' => $numero($this->input('tvq_numero')),
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'frais_hors_ile' => ['required', 'string', 'max:20'],
            'taxes_actives' => ['required', 'boolean'],
            // Taxes décochées : taux et numéros sont masqués à l'écran, donc ni validés ni changés (revue Pat, étape 2).
            'tps_taux' => ['exclude_if:taxes_actives,0', 'required', 'string', 'max:10'],
            'tvq_taux' => ['exclude_if:taxes_actives,0', 'required', 'string', 'max:10'],
            'tps_numero' => ['exclude_if:taxes_actives,0', 'nullable', 'regex:/^\d{9}RT\d{4}$/'],
            'tvq_numero' => ['exclude_if:taxes_actives,0', 'nullable', 'regex:/^\d{10}TQ\d{4}$/'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if (! $validator->errors()->has('frais_hors_ile')) {
                $cents = Montant::versCents($this->input('frais_hors_ile'));

                if ($cents === null) {
                    $validator->errors()->add('frais_hors_ile', 'Écrivez le montant en dollars, par exemple 60 ou 60,00.');
                } elseif ($cents > self::FRAIS_MAX_CENTS) {
                    $validator->errors()->add('frais_hors_ile', 'Les frais ne peuvent pas dépasser '.Format::montant(self::FRAIS_MAX_CENTS).'.');
                }
            }

            if (! $this->boolean('taxes_actives')) {
                return;
            }

            foreach (['tps_taux' => 'TPS', 'tvq_taux' => 'TVQ'] as $champ => $taxe) {
                if ($validator->errors()->has($champ)) {
                    continue;
                }

                $milliemes = Taux::versMilliemes($this->input($champ));

                if ($milliemes === null || $milliemes === 0 || $milliemes > 30_000) {
                    $validator->errors()->add($champ, 'Écrivez le taux de '.$taxe.' en pour cent, par exemple '.($taxe === 'TPS' ? '5' : '9,975').'.');
                }
            }
        }];
    }

    /** @return array<string, mixed> */
    public function reglages(): array
    {
        $v = $this->validated();
        $reglages = [
            'deplacement.frais_hors_ile_cents' => Montant::versCents($v['frais_hors_ile']),
            'taxes.actives' => (bool) $v['taxes_actives'],
        ];

        if ($reglages['taxes.actives']) {
            $reglages += [
                'taxes.tps_taux' => Taux::versMilliemes($v['tps_taux']),
                'taxes.tvq_taux' => Taux::versMilliemes($v['tvq_taux']),
                'taxes.tps_numero' => $v['tps_numero'] ? substr($v['tps_numero'], 0, 9).' '.substr($v['tps_numero'], 9) : null,
                'taxes.tvq_numero' => $v['tvq_numero'] ? substr($v['tvq_numero'], 0, 10).' '.substr($v['tvq_numero'], 10) : null,
            ];
        }

        return $reglages;
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'frais_hors_ile' => 'frais hors de l\'île', 'taxes_actives' => 'perception des taxes',
            'tps_taux' => 'taux de TPS', 'tvq_taux' => 'taux de TVQ', 'tps_numero' => 'numéro de TPS', 'tvq_numero' => 'numéro de TVQ',
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'tps_numero.regex' => 'Le numéro de TPS compte 9 chiffres, puis RT et 4 chiffres : 123456789 RT0001.',
            'tvq_numero.regex' => 'Le numéro de TVQ compte 10 chiffres, puis TQ et 4 chiffres : 1234567890 TQ0001.',
        ];
    }
}
