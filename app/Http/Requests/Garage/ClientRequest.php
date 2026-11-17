<?php

namespace App\Http\Requests\Garage;

use App\Models\Client;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Fiche client saisie par le garage (cahier M3). Seul le courriel est obligatoire avec le nom
 * (D23) ; l'adresse peut être complétée plus tard par le client.
 */
class ClientRequest extends FormRequest
{
    /** Libellés des champs, aussi utilisés par le journal (noms de champs modifiés, jamais les valeurs). */
    public const LIBELLES = [
        'first_name' => 'prénom',
        'last_name' => 'nom',
        'email' => 'courriel',
        'phone' => 'téléphone',
        'address_line' => 'adresse',
        'city' => 'ville',
        'postal_code' => 'code postal',
        'contact_preference' => 'préférence de contact',
        'internal_notes' => 'notes internes',
    ];

    public function authorize(): bool
    {
        return $this->user('garage')?->can('clients') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $nettoyer = fn ($valeur) => is_string($valeur) ? (trim(preg_replace('/\s+/u', ' ', $valeur)) ?: null) : $valeur;

        $this->merge([
            'first_name' => $nettoyer($this->input('first_name')),
            'last_name' => $nettoyer($this->input('last_name')),
            'email' => is_string($this->input('email')) ? mb_strtolower(trim($this->input('email'))) : $this->input('email'),
            'phone' => self::normaliserTelephone($this->input('phone')),
            'address_line' => $nettoyer($this->input('address_line')),
            'city' => $nettoyer($this->input('city')),
            'postal_code' => self::normaliserCodePostal($this->input('postal_code')),
            'internal_notes' => is_string($this->input('internal_notes')) ? (trim($this->input('internal_notes')) ?: null) : null,
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        /** @var Client|null $client */
        $client = $this->route('client');

        return [
            'first_name' => ['required', 'string', 'max:60'],
            'last_name' => ['required', 'string', 'max:80'],
            // Unique même parmi les fiches supprimées : c'est l'index de la base qui l'exige.
            'email' => ['required', 'string', 'email:rfc', 'max:190', Rule::unique('clients', 'email')->ignore($client?->id)],
            'phone' => ['nullable', 'string', 'regex:/^\d{3}-\d{3}-\d{4}$/'],
            'address_line' => ['nullable', 'string', 'max:190'],
            'city' => ['nullable', 'string', 'max:80'],
            'postal_code' => ['nullable', 'string', 'regex:/^[ABCEGHJ-NPRSTVXY]\d[ABCEGHJ-NPRSTV-Z] \d[ABCEGHJ-NPRSTV-Z]\d$/'],
            'contact_preference' => ['required', Rule::in(['courriel', 'telephone'])],
            'internal_notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * Le courriel d'un compte déjà activé ne change que par le propriétaire (décision du créateur, 2026-11-16) :
     * sinon un employé pourrait y mettre le sien, puis prendre le compte par « mot de passe oublié ».
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            $client = $this->route('client');

            if ($client instanceof Client && $client->aEteActive() && ! $validator->errors()->has('email')
                && $this->input('email') !== $client->email && ! $this->user('garage')->estProprietaire()) {
                $validator->errors()->add('email', 'Ce client a activé son compte : seul le propriétaire peut changer son courriel.');
            }
        }];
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
            'email.unique' => 'Un client a déjà ce courriel. Cherchez-le dans la liste des clients.',
            'phone.regex' => 'Le téléphone doit compter 10 chiffres, par exemple 514-555-0123.',
            'postal_code.regex' => 'Le code postal doit ressembler à H2X 1Y4.',
        ];
    }

    /** « (514) 555 0123 », « 1 514 555-0123 » → « 514-555-0123 » ; toute autre saisie reste telle quelle (et sera refusée). */
    public static function normaliserTelephone(mixed $saisie): ?string
    {
        if (! is_string($saisie) || trim($saisie) === '') {
            return null;
        }

        $chiffres = preg_replace('/\D+/', '', $saisie);

        if (strlen($chiffres) === 11 && str_starts_with($chiffres, '1')) {
            $chiffres = substr($chiffres, 1);
        }

        return strlen($chiffres) === 10
            ? substr($chiffres, 0, 3).'-'.substr($chiffres, 3, 3).'-'.substr($chiffres, 6)
            : trim($saisie);
    }

    /** « h2x1y4 » → « H2X 1Y4 ». */
    public static function normaliserCodePostal(mixed $saisie): ?string
    {
        if (! is_string($saisie) || trim($saisie) === '') {
            return null;
        }

        $texte = strtoupper(preg_replace('/\s+/', '', $saisie));

        return strlen($texte) === 6 ? substr($texte, 0, 3).' '.substr($texte, 3) : strtoupper(trim($saisie));
    }
}
