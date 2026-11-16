<?php

namespace App\Http\Controllers\Garage;

use App\Http\Controllers\Controller;
use App\Http\Requests\Garage\ConnexionRequest;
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

        return redirect()->intended(route('garage.tableau-de-bord'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('garage')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('garage.connexion')->with('statut', 'Vous êtes déconnecté.');
    }
}
