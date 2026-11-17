<?php

namespace App\Http\Requests\Garage;

use App\Models\Appointment;
use App\Models\Client;
use App\Models\Service;
use App\Models\Vehicle;
use App\Support\Deplacement;
use App\Support\Montant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Rendez-vous pris ou modifié par le garage (cahier M7, droit « Demandes et rendez-vous »). Le contrôle d'horaire
 * (conflit, alertes) est fait par la porte, sous verrou : ici, la forme des champs seulement.
 * Frais de déplacement : vide = selon la zone (réglages), sinon un montant en dollars.
 */
class RendezVousRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('garage')?->can('rendez_vous') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $texte = fn (string $cle) => is_string($this->input($cle)) ? (trim(preg_replace('/[ \t]+/u', ' ', $this->input($cle))) ?: null) : $this->input($cle);

        $this->merge([
            'postal_code' => ClientRequest::normaliserCodePostal($this->input('postal_code')),
            'frais' => $texte('frais'),
            'notes_internes' => $texte('notes_internes'),
            'notes_client' => $texte('notes_client'),
            'message' => $texte('message'),
            'nouveau_mileage' => is_string($this->input('nouveau_mileage')) ? (preg_replace('/\s+/u', '', $this->input('nouveau_mileage')) ?: null) : null,
            'nouveau_year' => $this->input('nouveau_year') ?: null,
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rdv = $this->rendezVous();
        $client = $this->client();
        $servicesPermis = Service::query()->where('is_active', true)->pluck('slug')
            ->when($rdv, fn ($slugs) => $slugs->push($rdv->service->slug))->unique()->all();

        // Le véhicule actuel du rendez-vous reste permis même si le client l'a mis à la corbeille (revue Pat, P8).
        $permis = array_merge(['nouveau'], $client ? $client->vehicles()->pluck('ref')->all() : [], $rdv?->vehicle ? [$rdv->vehicle->ref] : []);

        return [
            'client' => [$rdv ? 'nullable' : 'required', 'string'],
            'version' => [$rdv ? 'required' : 'nullable', 'string', 'size:40'],
            'vehicule' => ['nullable', 'string', Rule::in($permis)],
            'nouveau_make' => ['exclude_unless:vehicule,nouveau', 'required', 'string', 'max:60'],
            'nouveau_model' => ['exclude_unless:vehicule,nouveau', 'required', 'string', 'max:60'],
            'nouveau_year' => ['exclude_unless:vehicule,nouveau', 'nullable', 'integer', 'between:1900,2050'],
            'nouveau_mileage' => ['exclude_unless:vehicule,nouveau', 'nullable', 'integer', 'between:0,2000000'],
            'service' => ['required', 'string', Rule::in($servicesPermis)],
            'address_line' => ['required', 'string', 'max:190'],
            'city' => ['required', 'string', 'max:80'],
            'postal_code' => ['required', 'string', 'regex:/^[ABCEGHJ-NPRSTVXY]\d[ABCEGHJ-NPRSTV-Z] \d[ABCEGHJ-NPRSTV-Z]\d$/'],
            'date' => ['required', 'date_format:Y-m-d'],
            'heure' => ['required', 'date_format:H:i'],
            'duree' => ['required', 'integer', 'between:15,600', 'multiple_of:5'],
            'frais' => ['nullable', 'string', 'max:12'],
            'notes_internes' => ['nullable', 'string', 'max:2000'],
            'notes_client' => ['nullable', 'string', 'max:1000'],
            'mode' => [$rdv ? 'required' : 'nullable', Rule::in(['appliquer', 'proposer'])],
            'message' => ['nullable', 'string', 'max:500'],
            'forcer' => ['nullable', 'boolean'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($this->filled('frais') && ! $validator->errors()->has('frais')) {
                $cents = Montant::versCents($this->input('frais'));

                if ($cents === null || $cents > 100_000) {
                    $validator->errors()->add('frais', 'Indiquez un montant en dollars (par exemple 60 ou 60,00), ou laissez vide pour appliquer vos réglages.');
                }
            }

        }];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'vehicule.in' => 'Choisissez un véhicule de ce client, ou ajoutez-en un.',
            'service.in' => 'Ce service n\'est plus proposé.',
            'postal_code.regex' => 'Le code postal doit ressembler à H2X 1Y4.',
            'duree.multiple_of' => 'La durée se compte par tranches de 5 minutes.',
            'heure.date_format' => 'L\'heure doit ressembler à 14:30.',
            'date.date_format' => 'La date doit ressembler à 2026-11-24.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'vehicule' => 'véhicule', 'nouveau_make' => 'marque', 'nouveau_model' => 'modèle', 'nouveau_year' => 'année',
            'nouveau_mileage' => 'kilométrage', 'address_line' => 'adresse', 'city' => 'ville', 'postal_code' => 'code postal',
            'duree' => 'durée', 'frais' => 'frais de déplacement', 'notes_internes' => 'notes internes',
            'notes_client' => 'mot du client', 'message' => 'message au client',
        ];
    }

    // ---------------------------------------------------------------- valeurs prêtes

    public function debut(): Carbon
    {
        return Carbon::createFromFormat('Y-m-d H:i', $this->validated('date').' '.$this->validated('heure'))->second(0);
    }

    public function service(): Service
    {
        return Service::query()->where('slug', $this->validated('service'))->firstOrFail();
    }

    /** @return array{address_line: string, city: string, postal_code: string} */
    public function adresse(): array
    {
        return [
            'address_line' => trim(preg_replace('/\s+/u', ' ', $this->validated('address_line'))),
            'city' => trim(preg_replace('/\s+/u', ' ', $this->validated('city'))),
            'postal_code' => $this->validated('postal_code'),
        ];
    }

    /**
     * null = selon la zone. En modification, si la ZONE change et que le champ garde l'ancien montant (pas touché),
     * les frais suivent la nouvelle zone (revue Pat, étape 4, P9) ; un montant retapé l'emporte toujours.
     */
    public function fraisCents(): ?int
    {
        if (! $this->filled('frais')) {
            return null;
        }

        $cents = Montant::versCents($this->validated('frais'));
        $rdv = $this->rendezVous();

        if ($rdv && $cents === $rdv->travel_fee_cents && Deplacement::zone($this->adresse()['postal_code'], $this->adresse()['city']) !== $rdv->travel_zone) {
            return null;
        }

        return $cents;
    }

    /**
     * Le véhicule choisi, ou celui que le garage ajoute à la fiche du client : NON enregistré ici, la porte l'écrit
     * dans la même transaction que le rendez-vous (pas de véhicule orphelin si l'horaire est refusé).
     */
    public function vehicule(Client $client): ?Vehicle
    {
        $choix = $this->validated('vehicule');

        if ($choix === 'nouveau') {
            return $client->vehicles()->make([
                'make' => trim($this->validated('nouveau_make')),
                'model' => trim($this->validated('nouveau_model')),
                'year' => $this->validated('nouveau_year') === null ? null : (int) $this->validated('nouveau_year'),
                'mileage' => $this->validated('nouveau_mileage') === null ? null : (int) $this->validated('nouveau_mileage'),
            ]);
        }

        if ($choix && ($rdv = $this->rendezVous()) && $rdv->vehicle?->ref === $choix) {
            return $rdv->vehicle; // le sien, même à la corbeille
        }

        return $choix ? $client->vehicles()->where('ref', $choix)->first() : null;
    }

    public function rendezVous(): ?Appointment
    {
        $rdv = $this->route('rdv');

        return $rdv instanceof Appointment ? $rdv : null;
    }

    public function client(): ?Client
    {
        if ($rdv = $this->rendezVous()) {
            return $rdv->client;
        }

        $ref = $this->input('client');

        return is_string($ref) ? Client::query()->where('ref', $ref)->where('status', '!=', 'desactive')->first() : null;
    }
}
