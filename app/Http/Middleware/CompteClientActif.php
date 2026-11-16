<?php

namespace App\Http\Middleware;

use App\Enums\StatutClient;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Un client désactivé par le garage pendant sa session est déconnecté à sa requête suivante.
 * (Une fiche supprimée disparaît d'elle-même : la garde ne la retrouve plus.)
 */
class CompteClientActif
{
    public function handle(Request $request, Closure $next): Response
    {
        $client = Auth::guard('client')->user();

        if ($client && $client->status !== StatutClient::Actif) {
            Auth::guard('client')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('client.connexion')
                ->with('erreur', 'Votre accès à l\'espace client est suspendu. Appelez le garage au '.config('garage.telephone').'.');
        }

        return $next($request);
    }
}
