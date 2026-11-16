<?php

namespace App\Http\Controllers\Garage;

use App\Http\Controllers\Controller;
use App\Http\Requests\Garage\ConnexionRequest;
use App\Support\Porte;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class ConnexionController extends Controller
{
    public function create(): View
    {
        return view('garage.connexion');
    }

    public function store(ConnexionRequest $request): RedirectResponse
    {
        $request->authentifier();
        $request->session()->regenerate();

        $utilisateur = Auth::guard('garage')->user();
        $utilisateur->forceFill(['last_login_at' => now()])->save();

        return Porte::redirigerApresConnexion($request, 'garage', route('garage.tableau-de-bord'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Porte::deconnecter($request, 'garage');

        return redirect()->route('garage.connexion')->with('statut', 'Vous êtes déconnecté.');
    }
}
