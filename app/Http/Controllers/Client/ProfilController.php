<?php

namespace App\Http\Controllers\Client;

use App\Enums\ActionJournal;
use App\Http\Controllers\Controller;
use App\Http\Requests\Garage\ClientRequest;
use App\Support\Journal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/**
 * Mon profil (cahier M5) : coordonnées et adresse d'intervention, courriel (mot de passe exigé, ancienne adresse
 * avertie — décision du créateur du 2026-11-16), mot de passe. Les notes internes du garage n'y sont jamais.
 */
class ProfilController extends Controller
{
    public function edit(Request $request): View
    {
        return view('client.profil', ['client' => $request->user('client')]);
    }

    public function update(Request $request): RedirectResponse
    {
        $client = $request->user('client');
        $request->merge([
            'phone' => ClientRequest::normaliserTelephone($request->input('phone')),
            'postal_code' => ClientRequest::normaliserCodePostal($request->input('postal_code')),
        ]);

        $donnees = $request->validateWithBag('coordonnees', [
            'first_name' => ['required', 'string', 'max:60'],
            'last_name' => ['required', 'string', 'max:80'],
            'phone' => ['nullable', 'string', 'regex:/^\d{3}-\d{3}-\d{4}$/'],
            'address_line' => ['nullable', 'string', 'max:190'],
            'city' => ['nullable', 'string', 'max:80'],
            'postal_code' => ['nullable', 'string', 'regex:/^[ABCEGHJ-NPRSTVXY]\d[ABCEGHJ-NPRSTV-Z] \d[ABCEGHJ-NPRSTV-Z]\d$/'],
            'contact_preference' => ['required', Rule::in(['courriel', 'telephone'])],
        ], [
            'phone.regex' => 'Le téléphone doit compter 10 chiffres, par exemple 514-555-0123.',
            'postal_code.regex' => 'Le code postal doit ressembler à H2X 1Y4.',
        ], ClientRequest::LIBELLES);

        // Champs listés un à un : jamais de remplissage en masse (statut, notes internes…).
        $client->forceFill(array_map(fn ($v) => is_string($v) ? (trim($v) ?: null) : $v, $donnees));
        $changes = array_keys($client->getDirty());
        $client->save();
        $client->noterActivite();

        return redirect()->route('client.profil')->with('statut', $changes === [] ? 'Aucun changement à enregistrer.' : 'Vos coordonnées sont enregistrées.');
    }

    public function courriel(Request $request): RedirectResponse
    {
        $client = $request->user('client');
        $request->merge(['email' => is_string($request->input('email')) ? mb_strtolower(trim($request->input('email'))) : null]);

        $request->validateWithBag('courriel', [
            'email' => ['required', 'string', 'email:rfc', 'max:190', Rule::unique('clients', 'email')->ignore($client->id)],
            'mot_de_passe_courriel' => ['bail', 'required', 'string', 'current_password:client'],
        ], [
            'email.unique' => 'Cette adresse est déjà utilisée par un autre compte.',
            'mot_de_passe_courriel.current_password' => 'Ce n\'est pas votre mot de passe actuel.',
        ], ['email' => 'nouveau courriel', 'mot_de_passe_courriel' => 'mot de passe actuel']);

        $ancienne = $client->email;
        if ($request->input('email') === $ancienne) {
            return redirect()->route('client.profil')->with('statut', 'C\'est déjà votre adresse.');
        }

        $client->forceFill(['email' => $request->input('email')])->save();
        $client->noterActivite();
        $client->avertirAncienneAdresse($ancienne);
        Journal::consigner(null, ActionJournal::ClientCourrielModifie, $client);

        return redirect()->route('client.profil')->with('statut', 'Votre courriel est changé : connectez-vous désormais avec cette adresse. Un avis est parti à l\'ancienne.');
    }

    public function motDePasse(Request $request): RedirectResponse
    {
        $client = $request->user('client');

        $request->validateWithBag('motDePasse', [
            'mot_de_passe_actuel' => ['bail', 'required', 'string', 'current_password:client'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ], [
            'mot_de_passe_actuel.current_password' => 'Ce n\'est pas votre mot de passe actuel.',
        ], ['mot_de_passe_actuel' => 'mot de passe actuel', 'password' => 'nouveau mot de passe']);

        $client->forceFill(['password' => $request->input('password'), 'remember_token' => Str::random(60)])->save();
        // Les autres sessions ouvertes se ferment (auth.session compare l'empreinte) ; celle-ci reste ouverte.
        $request->session()->put('password_hash_client', $client->getAuthPassword());
        Journal::consigner(null, ActionJournal::ClientMotDePasseChange, $client);

        return redirect()->route('client.profil')->with('statut', 'Votre mot de passe est changé.');
    }
}
