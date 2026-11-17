<?php

namespace App\Support;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Les deux portes (garage, client) partagent la même session de navigateur : ce qui concerne
 * l'une ne doit pas toucher l'autre (revue Pat, 2026-11-16).
 */
final class Porte
{
    /**
     * Déconnecte une seule porte : l'autre reste ouverte. L'identifiant de session et le jeton CSRF
     * sont tout de même renouvelés (pas de fixation de session).
     */
    public static function deconnecter(Request $request, string $garde): void
    {
        Auth::guard($garde)->logout();
        $request->session()->forget('password_hash_'.$garde);
        $request->session()->regenerate(true);
        $request->session()->regenerateToken();
    }

    /**
     * Après connexion : la page demandée avant la connexion, seulement si elle appartient à la même porte.
     * (Laravel garde une seule « page demandée » pour toute la session.)
     */
    public static function redirigerApresConnexion(Request $request, string $garde, string $parDefaut): RedirectResponse
    {
        $cible = $request->session()->pull('url.intended');
        $chemin = is_string($cible) ? (string) parse_url($cible, PHP_URL_PATH) : '';
        $estGarage = $chemin === '/garage' || str_starts_with($chemin, '/garage/');
        // Un flux JSON (calendrier, heures libres) n'est pas une page où revenir (revue Pat, étape 5, D11).
        $estFlux = in_array($chemin, ['/garage/calendrier/evenements', '/garage/rendez-vous/heures-libres'], true);

        if ($chemin !== '' && ! $estFlux && $estGarage === ($garde === 'garage')) {
            return redirect()->to($cible);
        }

        return redirect()->to($parDefaut);
    }

    /** Masque les adresses courriel d'un message d'erreur avant de l'écrire dans les journaux (Loi 25). */
    public static function sansCourriel(string $message): string
    {
        return (string) preg_replace('/[^\s<>"\'@]+@[^\s<>"\'@]+/u', '[courriel]', $message);
    }
}
