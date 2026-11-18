<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Démo sur test.afskills.com (étape 7a, cahier D24) : tout le site derrière un mot de passe commun (authentification
 * HTTP de base), et jamais indexé par les moteurs de recherche. Actif seulement si DEMO_ACCES_MOT_DE_PASSE est réglé ;
 * sans lui (poste local, production), le site passe tel quel. Les comptes du garage et des clients restent exigés
 * derrière : ce mot de passe ne fait qu'ouvrir la porte du site.
 */
class ProtectionDemo
{
    public function handle(Request $request, Closure $next): Response
    {
        $motDePasse = (string) config('garage.demo.mot_de_passe');

        if ($motDePasse === '') {
            return $next($request);
        }

        $utilisateur = (string) config('garage.demo.utilisateur');
        $permis = hash_equals($utilisateur, (string) $request->getUser()) && hash_equals($motDePasse, (string) $request->getPassword());

        $reponse = $permis
            ? $next($request)
            : response('Démonstration privée : identifiant et mot de passe de la démo requis.', 401, [
                'WWW-Authenticate' => 'Basic realm="Demo Garage Boss PAM", charset="UTF-8"',
                'Content-Type' => 'text/plain; charset=UTF-8',
            ]);

        $reponse->headers->set('X-Robots-Tag', 'noindex, nofollow, noarchive');

        return $reponse;
    }
}
