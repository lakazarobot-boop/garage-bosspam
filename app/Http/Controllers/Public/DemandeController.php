<?php

namespace App\Http\Controllers\Public;

use App\Enums\StatutDemande;
use App\Http\Controllers\Controller;
use App\Http\Requests\Garage\ClientRequest;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Notifications\Client\AccuseDemande;
use App\Notifications\Garage\NouvelleDemande;
use App\Support\Avis;
use App\Support\PiecesJointes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Formulaire de demande d'un visiteur (cahier M2) : rendez-vous ou soumission, sans compte. Consentement Loi 25,
 * champ piège et limite de débit contre les robots. Le garage la convertit en client depuis son tableau de bord.
 * Accusé de réception et avis au garage par courriel : étape 6 (M12).
 */
class DemandeController extends Controller
{
    public const PERIODES = [
        'des_que_possible' => 'Dès que possible',
        'cette_semaine' => 'Cette semaine',
        'semaine_prochaine' => 'La semaine prochaine',
        'ce_mois' => 'Dans le mois',
        'pas_presse' => 'Je ne suis pas pressé',
    ];

    public const PHOTOS_MAX = 3;

    /** Prénom ou nom : lettres (accents compris), espaces, traits d'union, apostrophes et points (« J.-P. O'Neil »). */
    public const NOM = '/^[\pL\pM][\pL\pM \'’.\-]*$/u';

    public function create(): View
    {
        return view('public.demande', [
            'services' => Service::query()->where('is_active', true)->ordonnes()->get(),
            'periodes' => self::PERIODES,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        // Champ piège invisible : un robot le remplit, une personne non. On fait mine d'accepter, sans rien garder.
        if (filled($request->input('site_web'))) {
            return redirect()->route('demande.merci');
        }

        $texte = fn ($v) => is_string($v) ? (trim(preg_replace('/\s+/u', ' ', $v)) ?: null) : null;
        $request->merge([
            'first_name' => $texte($request->input('first_name')),
            'last_name' => $texte($request->input('last_name')),
            'email' => is_string($request->input('email')) ? mb_strtolower(trim($request->input('email'))) : null,
            'phone' => ClientRequest::normaliserTelephone($request->input('phone')),
            'city' => $texte($request->input('city')),
            'postal_code' => ClientRequest::normaliserCodePostal($request->input('postal_code')),
            'vehicle_make' => $texte($request->input('vehicle_make')),
            'vehicle_model' => $texte($request->input('vehicle_model')),
            'vehicle_year' => $request->input('vehicle_year') ?: null,
            'message' => is_string($request->input('message')) ? (trim($request->input('message')) ?: null) : null,
        ]);

        $v = $request->validate([
            // Un nom, pas un message : lettres, espaces, traits d'union, apostrophes et points (revue Pat, étape 6, D14).
            'first_name' => ['required', 'string', 'max:60', 'regex:'.self::NOM],
            'last_name' => ['required', 'string', 'max:80', 'regex:'.self::NOM],
            'email' => ['required', 'string', 'email:rfc', 'max:190'],
            'phone' => ['required', 'string', 'regex:/^\d{3}-\d{3}-\d{4}$/'],
            'city' => ['required', 'string', 'max:80'],
            'postal_code' => ['nullable', 'string', 'regex:/^[ABCEGHJ-NPRSTVXY]\d[ABCEGHJ-NPRSTV-Z] \d[ABCEGHJ-NPRSTV-Z]\d$/'],
            'vehicle_make' => ['nullable', 'string', 'max:60'],
            'vehicle_model' => ['nullable', 'string', 'max:60'],
            'vehicle_year' => ['nullable', 'integer', 'between:1900,2050'],
            'service' => ['required', 'string', Rule::in(array_merge(['inconnu'], Service::query()->where('is_active', true)->pluck('slug')->all()))],
            'preferred_period' => ['required', Rule::in(array_keys(self::PERIODES))],
            'message' => ['nullable', 'string', 'max:2000'],
            'photos' => ['nullable', 'array', 'max:'.self::PHOTOS_MAX],
            'photos.*' => PiecesJointes::regles(),
            'consentement' => ['accepted'],
        ], [
            'first_name.regex' => 'Le prénom ne peut contenir que des lettres, des espaces, des traits d\'union et des apostrophes.',
            'last_name.regex' => 'Le nom ne peut contenir que des lettres, des espaces, des traits d\'union et des apostrophes.',
            'phone.regex' => 'Le téléphone doit compter 10 chiffres, par exemple 514-555-0123.',
            'postal_code.regex' => 'Le code postal doit ressembler à H2X 1Y4.',
            'consentement.accepted' => 'Pour envoyer la demande, acceptez que le garage utilise ces renseignements pour vous répondre.',
            'photos.max' => 'Trois photos au plus.',
            'photos.*.mimes' => 'Photos JPEG, PNG, WebP ou iPhone (HEIC) seulement.',
            'photos.*.max' => 'Une photo dépasse 10 Mo.',
        ], [
            'first_name' => 'prénom', 'last_name' => 'nom', 'email' => 'courriel', 'phone' => 'téléphone', 'city' => 'ville',
            'postal_code' => 'code postal', 'vehicle_make' => 'marque', 'vehicle_model' => 'modèle', 'vehicle_year' => 'année',
            'service' => 'service', 'preferred_period' => 'période souhaitée', 'message' => 'message',
        ]);

        $demande = new ServiceRequest;
        $demande->forceFill([
            'first_name' => $v['first_name'], 'last_name' => $v['last_name'], 'email' => $v['email'], 'phone' => $v['phone'],
            'city' => $v['city'], 'postal_code' => $v['postal_code'],
            'vehicle_make' => $v['vehicle_make'], 'vehicle_model' => $v['vehicle_model'],
            'vehicle_year' => $v['vehicle_year'] === null ? null : (int) $v['vehicle_year'],
            'service_id' => $v['service'] === 'inconnu' ? null : Service::query()->where('slug', $v['service'])->value('id'),
            'preferred_period' => $v['preferred_period'],
            'message' => $v['message'],
            'consent_at' => now(),
            'privacy_policy_version' => config('garage.politique_version'),
            'status' => StatutDemande::Nouvelle,
            'last_exchange_at' => now(),
        ])->save();

        foreach ($request->file('photos', []) as $fichier) {
            PiecesJointes::enregistrer($fichier, $demande);
        }

        // N° 1 (modélisation § 7) : accusé au visiteur, avis au garage — après la réponse.
        Avis::aLAdresse($demande->email, new AccuseDemande($demande));
        Avis::auGarage('rendez_vous', new NouvelleDemande($demande));

        return redirect()->route('demande.merci')->with('demande', $demande->ref);
    }

    public function merci(Request $request): View
    {
        return view('public.demande-merci', ['ref' => $request->session()->get('demande')]);
    }
}
