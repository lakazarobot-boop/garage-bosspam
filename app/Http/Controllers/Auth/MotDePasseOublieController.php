<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\Porte;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Contracts\Auth\CanResetPassword;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as RegleMotDePasse;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

use function Illuminate\Support\defer;

/**
 * « Mot de passe oublié » (cahier M4, modélisation § 7 n° 15), commun aux deux portes.
 *
 * - La réponse est la même qu'un compte existe ou non (on ne révèle pas qui est client).
 * - Le courriel n'est jamais mis dans l'adresse du lien : la personne le retape sur le formulaire.
 * - Seuls les comptes actifs reçoivent un lien (conditions()).
 */
abstract class MotDePasseOublieController extends Controller
{
    abstract protected function broker(): string;

    /** @return array<string, mixed> conditions ajoutées à la recherche du compte */
    abstract protected function conditions(): array;

    /** @return array{action_demande: string, action_nouveau: string, connexion: string} */
    abstract protected function routes(): array;

    abstract protected function espace(): string;

    abstract protected function apresReinitialisation(CanResetPassword $compte): void;

    public function demande(): View
    {
        return view('auth.mot-de-passe-demande', ['routes' => $this->routes(), 'espace' => $this->espace()]);
    }

    public function envoyer(Request $request): RedirectResponse
    {
        $donnees = $request->validate(['email' => ['required', 'string', 'email']], [], ['email' => 'courriel']);
        $identifiants = ['email' => mb_strtolower(trim($donnees['email']))] + $this->conditions();
        $broker = $this->broker();

        defer(function () use ($broker, $identifiants) {
            try {
                Password::broker($broker)->sendResetLink($identifiants);
            } catch (Throwable $erreur) {
                Log::error('Lien de mot de passe non parti', ['broker' => $broker, 'erreur' => Porte::sansCourriel($erreur->getMessage())]);
            }
        });

        return back()->with('statut', 'Si un compte actif correspond à ce courriel, un lien vient d\'y être envoyé. Pensez à regarder dans les courriels indésirables.');
    }

    public function formulaire(string $jeton): View
    {
        return view('auth.mot-de-passe-nouveau', ['jeton' => $jeton, 'routes' => $this->routes(), 'espace' => $this->espace()]);
    }

    public function reinitialiser(Request $request): RedirectResponse
    {
        $donnees = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string', 'confirmed', RegleMotDePasse::defaults()],
        ], [], ['email' => 'courriel', 'password' => 'mot de passe']);

        $identifiants = [
            'email' => mb_strtolower(trim($donnees['email'])),
            'password' => $donnees['password'],
            'password_confirmation' => $request->input('password_confirmation'),
            'token' => $donnees['token'],
        ] + $this->conditions();

        $resultat = Password::broker($this->broker())->reset($identifiants, function ($compte, string $motDePasse) {
            $compte->forceFill([
                'password' => $motDePasse,
                'remember_token' => Str::random(60), // les « rester connecté » des autres appareils tombent
            ])->save();

            event(new PasswordReset($compte));
            $this->apresReinitialisation($compte);
        });

        if ($resultat !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages([
                'email' => 'Ce lien n\'est plus valide, ou il ne correspond pas à ce courriel. Demandez un nouveau lien.',
            ]);
        }

        return redirect()->route($this->routes()['connexion'])
            ->with('statut', 'Votre mot de passe a été changé. Connectez-vous avec le nouveau.');
    }
}
