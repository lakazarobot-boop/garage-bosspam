<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Site d'essai (test.afskills.com) : deux réglages du .env, rien d'autre ne change par rapport au site final.
 *
 * - SITE_INDEXABLE (faux par défaut) : tant qu'il est faux, chaque page porte « noindex » ; le site reste ouvert à
 *   tous mais n'apparaît pas dans Google. Le jour du transfert sur le domaine du client : SITE_INDEXABLE=true.
 * - ACCES_PRIVE_MOT_DE_PASSE (facultatif) : s'il est réglé, tout le site passe derrière un identifiant et un mot de
 *   passe communs (authentification HTTP de base). Vide depuis le 2026-11-18 : le site s'ouvre dès qu'on met le lien.
 *
 * Les comptes du garage et des clients restent exigés derrière, dans tous les cas.
 */
class AccesPrive
{
    public function handle(Request $request, Closure $next): Response
    {
        $motDePasse = (string) config('garage.acces_prive.mot_de_passe');

        $reponse = $motDePasse === '' || $this->permis($request, $motDePasse)
            ? $next($request)
            : response('Site privé : identifiant et mot de passe requis.', 401, [
                'WWW-Authenticate' => 'Basic realm="Garage Boss PAM", charset="UTF-8"',
                'Content-Type' => 'text/plain; charset=UTF-8',
            ]);

        if ($motDePasse !== '' || ! config('garage.indexable')) {
            $reponse->headers->set('X-Robots-Tag', 'noindex, nofollow, noarchive');
        }

        return $reponse;
    }

    private function permis(Request $request, string $motDePasse): bool
    {
        $utilisateur = (string) config('garage.acces_prive.utilisateur');

        return hash_equals($utilisateur, (string) $request->getUser()) && hash_equals($motDePasse, (string) $request->getPassword());
    }
}
