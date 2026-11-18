<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Site privé pendant les essais (test.afskills.com, étape 7a) : tout le site derrière un identifiant et un mot de
 * passe communs (authentification HTTP de base), jamais indexé. Actif seulement si ACCES_PRIVE_MOT_DE_PASSE est
 * réglé : le jour du transfert sur le domaine du client, on vide cette ligne du .env et le site s'ouvre, sans rien
 * changer d'autre. Les comptes du garage et des clients restent exigés derrière.
 */
class AccesPrive
{
    public function handle(Request $request, Closure $next): Response
    {
        $motDePasse = (string) config('garage.acces_prive.mot_de_passe');

        if ($motDePasse === '') {
            return $next($request);
        }

        $utilisateur = (string) config('garage.acces_prive.utilisateur');
        $permis = hash_equals($utilisateur, (string) $request->getUser()) && hash_equals($motDePasse, (string) $request->getPassword());

        $reponse = $permis
            ? $next($request)
            : response('Site privé : identifiant et mot de passe requis.', 401, [
                'WWW-Authenticate' => 'Basic realm="Garage Boss PAM", charset="UTF-8"',
                'Content-Type' => 'text/plain; charset=UTF-8',
            ]);

        $reponse->headers->set('X-Robots-Tag', 'noindex, nofollow, noarchive');

        return $reponse;
    }
}
