<?php

namespace App\Http\Middleware;

use App\Support\Porte;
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
            Porte::deconnecter($request, 'garage');

            return redirect()->route('garage.connexion')
                ->with('statut', 'Votre accès au tableau de bord a été désactivé.');
        }

        return $next($request);
    }
}
