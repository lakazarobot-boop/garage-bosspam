<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Http\Requests\Client\ConnexionRequest;
use App\Support\Porte;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class ConnexionController extends Controller
{
    public function create(): View
    {
        return view('client.connexion');
    }

    public function store(ConnexionRequest $request): RedirectResponse
    {
        $request->authentifier();
        $request->session()->regenerate();

        $client = Auth::guard('client')->user();
        $client->forceFill(['last_login_at' => now()])->save();
        $client->noterActivite();

        return Porte::redirigerApresConnexion($request, 'client', route('client.espace'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Porte::deconnecter($request, 'client');

        return redirect()->route('client.connexion')->with('statut', 'Vous êtes déconnecté. À bientôt !');
    }
}
