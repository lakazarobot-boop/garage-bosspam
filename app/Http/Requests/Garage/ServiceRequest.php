<?php

namespace App\Http\Requests\Garage;

use App\Enums\ModeConfirmation;
use App\Enums\TypePrix;
use App\Models\Service;
use App\Support\Format;
use App\Support\Montant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Création et modification d'un service (cahier M9) — droit « Services et prix ».
 * Le prix se saisit en dollars (« 60 », « 79,99 ») et se stocke en cents.
 */
class ServiceRequest extends FormRequest
{
    /** Libellés des champs, aussi utilisés par le journal. */
    public const LIBELLES = [
        'name' => 'nom',
        'description' => 'description',
        'duration_minutes' => 'durée',
        'buffer_minutes' => 'temps de route',
        'price_type' => 'type de prix',
        'price_cents' => 'prix',
        'prix' => 'prix',
        'show_price' => 'affichage du prix',
        'approval_mode' => 'confirmation',
        'suspended_until' => 'suspension',
        'suspension_message' => 'message de suspension',
    ];

    /** Durées proposées : de 15 min à 8 h, au quart d'heure. */
    public static function durees(): array
    {
        return range(15, 480, 15);
    }

    /** Temps de route entre deux clients : de 0 à 2 h, au quart d'heure. */
    public static function battements(): array
    {
        return range(0, 120, 15);
    }

    public function authorize(): bool
    {
        return $this->user('garage')?->can('services') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $nettoyer = fn ($valeur) => is_string($valeur) ? (trim(preg_replace('/\s+/u', ' ', $valeur)) ?: null) : $valeur;

        // Une suspension déjà échue renvoyée telle quelle (ancienne page ouverte) est simplement levée,
        // au lieu de bloquer tout l'enregistrement (revue Pat, étape 2).
        $service = $this->route('service');
        $suspension = $this->input('suspended_until') ?: null;
        if ($service instanceof Service && $suspension !== null && ! $service->estSuspendu()
            && $service->suspended_until?->toDateString() === $suspension) {
            $suspension = null;
        }

        $this->merge([
            'name' => $nettoyer($this->input('name')),
            'description' => is_string($this->input('description')) ? (trim($this->input('description')) ?: null) : null,
            'prix' => is_string($this->input('prix')) ? (trim($this->input('prix')) ?: null) : null,
            'suspension_message' => $nettoyer($this->input('suspension_message')),
            'suspended_until' => $suspension,
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        /** @var Service|null $service */
        $service = $this->route('service');

        return [
            'name' => ['required', 'string', 'max:80', Rule::unique('services', 'name')->ignore($service?->id)],
            'description' => ['nullable', 'string', 'max:500'],
            'duration_minutes' => ['required', 'integer', Rule::in(self::durees())],
            'buffer_minutes' => ['required', 'integer', Rule::in(self::battements())],
            'price_type' => ['required', Rule::enum(TypePrix::class)],
            'prix' => ['nullable', 'string', 'max:20'],
            'show_price' => ['required', 'boolean'],
            'approval_mode' => ['required', Rule::enum(ModeConfirmation::class)],
            'suspended_until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'suspension_message' => ['nullable', 'string', 'max:160'],
        ];
    }

    /** Le montant : obligatoire pour un prix fixe ou « à partir de », lisible, et sans excès. */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->hasAny(['price_type', 'prix'])) {
                return;
            }

            $type = TypePrix::from($this->input('price_type'));

            if (! $type->demandeUnMontant()) {
                return;
            }

            if ($this->input('prix') === null) {
                $validator->errors()->add('prix', 'Indiquez le montant, ou choisissez « Sur soumission ».');

                return;
            }

            $cents = Montant::versCents($this->input('prix'));

            if ($cents === null) {
                $validator->errors()->add('prix', 'Écrivez le montant en dollars, par exemple 89,99.');
            } elseif ($cents > 1_000_000) {
                $validator->errors()->add('prix', 'Le montant ne peut pas dépasser '.Format::montant(1_000_000).'.');
            }
        }];
    }

    /** Valeurs prêtes pour le modèle (prix en cents, null pour « sur soumission »). */
    public function donnees(): array
    {
        $donnees = $this->safe()->except(['prix']);
        $type = TypePrix::from($donnees['price_type']);

        $donnees['price_cents'] = $type->demandeUnMontant() ? Montant::versCents($this->input('prix')) : null;
        $donnees['duration_minutes'] = (int) $donnees['duration_minutes'];
        $donnees['buffer_minutes'] = (int) $donnees['buffer_minutes'];
        $donnees['show_price'] = (bool) $donnees['show_price'];

        if ($donnees['suspended_until'] === null) {
            $donnees['suspension_message'] = null;
        }

        return $donnees;
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return self::LIBELLES;
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'name.unique' => 'Un service porte déjà ce nom.',
            'suspended_until.after_or_equal' => 'La fin de la suspension ne peut pas être dans le passé.',
            'duration_minutes.in' => 'Choisissez une durée dans la liste.',
            'buffer_minutes.in' => 'Choisissez un temps de route dans la liste.',
        ];
    }
}
