<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Un employé désactivé pendant sa session est déconnecté à sa requête suivante.
 */
class CompteGarageActif
{
    public function handle(Request $request, Closure $next): Response
    {
        $utilisateur = Auth::guard('garage')->user();

        if ($utilisateur && ! $utilisateur->is_active) {
            Auth::guard('garage')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('garage.connexion')
                ->with('statut', 'Votre accès au tableau de bord a été désactivé.');
        }

        return $next($request);
    }
}
