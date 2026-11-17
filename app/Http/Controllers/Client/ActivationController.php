<?php

namespace App\Http\Controllers\Client;

use App\Enums\ActionJournal;
use App\Enums\StatutClient;
use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Notifications\Garage\CompteActive;
use App\Support\Avis;
use App\Support\CodeAcces;
use App\Support\Journal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rules\Password as RegleMotDePasse;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * « Activer mon compte » (cahier M4, modélisation § 4.4) :
 * ① code → ② le client retape son courriel (indice masqué), choisit son mot de passe et consent
 * → compte actif, code effacé, client connecté.
 *
 * Protection : 5 essais par 15 minutes et par adresse IP, communs aux deux étapes ; réponse identique
 * que le code soit faux, déjà utilisé ou désactivé. L'étape ② expire au bout de 30 minutes.
 */
class ActivationController extends Controller
{
    public const ESSAIS_MAXIMUM = 5;

    private const DUREE_ETAPE_MINUTES = 30;

    private const CLE_SESSION = 'activation';

    public function code(): View
    {
        return view('client.activation.code');
    }

    public function verifierCode(Request $request): RedirectResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:40']], [], ['code' => 'code d\'activation']);
        $this->verifierLimite($request, 'code');

        $normalise = CodeAcces::normaliser($request->input('code'));
        $client = $normalise ? Client::query()->parCodeAcces($normalise)->first() : null;

        if (! $client) {
            RateLimiter::hit($this->cleDeLimite($request), 15 * 60);

            throw ValidationException::withMessages([
                'code' => 'Ce code ne fonctionne pas. Vérifiez-le (il ressemble à BP-7K2M-9QXA) ou appelez le garage au '.reglage('garage.telephone').'.',
            ]);
        }

        $request->session()->put(self::CLE_SESSION, [
            'client' => $client->id,
            'empreinte' => $client->access_code_hash,
            'debut' => now()->timestamp,
        ]);

        return redirect()->route('client.activer.compte');
    }

    public function compte(Request $request): View|RedirectResponse
    {
        $client = $this->clientEnCours($request);

        if (! $client) {
            return redirect()->route('client.activer')
                ->with('erreur', 'Votre session d\'activation a expiré. Entrez de nouveau votre code.');
        }

        return view('client.activation.compte', compact('client'));
    }

    public function activer(Request $request): RedirectResponse
    {
        $client = $this->clientEnCours($request);

        if (! $client) {
            return redirect()->route('client.activer')
                ->with('erreur', 'Votre session d\'activation a expiré. Entrez de nouveau votre code.');
        }

        $donnees = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string', 'confirmed', RegleMotDePasse::defaults()],
            'consentement' => ['accepted'],
        ], [
            'consentement.accepted' => 'Pour activer votre compte, vous devez accepter la politique de confidentialité.',
        ], ['email' => 'courriel', 'password' => 'mot de passe']);

        $this->verifierLimite($request, 'email');

        if (! hash_equals(mb_strtolower((string) $client->email), mb_strtolower(trim($donnees['email'])))) {
            RateLimiter::hit($this->cleDeLimite($request), 15 * 60);

            throw ValidationException::withMessages([
                'email' => 'Ce courriel n\'est pas celui que le garage a noté. Vérifiez-le, ou appelez le garage pour le faire corriger.',
            ]);
        }

        $client->forceFill([
            'password' => $donnees['password'],
            'status' => StatutClient::Actif,
            'activated_at' => now(),
            'privacy_consent_at' => now(),
            'privacy_policy_version' => config('garage.politique_version'),
            'access_code_hash' => null,       // usage unique : le code est effacé (modélisation § 4.4)
            'access_code_encrypted' => null,
            'last_login_at' => now(),
            'last_activity_at' => now(),
            'retention_notice_sent_at' => null,
        ])->save();

        Journal::consigner(null, ActionJournal::ClientActive, $client);
        Avis::auGarage('clients', new CompteActive($client)); // n° 3 : cloche seulement
        RateLimiter::clear($this->cleDeLimite($request));
        $request->session()->forget(self::CLE_SESSION);

        Auth::guard('client')->login($client);
        $request->session()->regenerate();

        return redirect()->route('client.espace')->with('statut', 'Bienvenue ! Votre compte est activé.');
    }

    /** Le client de l'étape ②, seulement si son code n'a ni servi ni changé entre-temps et que l'étape n'a pas expiré. */
    private function clientEnCours(Request $request): ?Client
    {
        $etape = $request->session()->get(self::CLE_SESSION);

        if (! is_array($etape) || now()->timestamp - (int) ($etape['debut'] ?? 0) > self::DUREE_ETAPE_MINUTES * 60) {
            $request->session()->forget(self::CLE_SESSION);

            return null;
        }

        $client = Client::query()
            ->whereKey((int) $etape['client'])
            ->where('status', StatutClient::Invite->value)
            ->where('access_code_hash', (string) $etape['empreinte'])
            ->first();

        if (! $client) {
            $request->session()->forget(self::CLE_SESSION);
        }

        return $client;
    }

    private function verifierLimite(Request $request, string $champ): void
    {
        if (! RateLimiter::tooManyAttempts($this->cleDeLimite($request), self::ESSAIS_MAXIMUM)) {
            return;
        }

        $request->session()->forget(self::CLE_SESSION);
        $minutes = (int) ceil(RateLimiter::availableIn($this->cleDeLimite($request)) / 60);

        throw ValidationException::withMessages([
            $champ => "Trop d'essais. Réessayez dans {$minutes} minute".($minutes > 1 ? 's' : '').', ou appelez le garage au '.reglage('garage.telephone').'.',
        ]);
    }

    private function cleDeLimite(Request $request): string
    {
        return 'activation|'.hash_hmac('sha256', (string) $request->ip(), (string) config('app.key')); // revue Pat, étape 6, D17
    }
}
