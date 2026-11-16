<?php

namespace App\Http\Controllers\Garage;

use App\Enums\ActionJournal;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Journal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as RegleMotDePasse;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * L'employé invité choisit son mot de passe (cahier M11). Jeton de la table `user_invitation_tokens`
 * (7 jours) : il ne vaut que pour un compte actif qui n'a jamais choisi de mot de passe.
 */
class InvitationController extends Controller
{
    public function formulaire(string $jeton): View
    {
        return view('garage.invitation', compact('jeton'));
    }

    public function accepter(Request $request): RedirectResponse
    {
        $donnees = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string', 'confirmed', RegleMotDePasse::defaults()],
        ], [], ['email' => 'courriel', 'password' => 'mot de passe']);

        $employe = null;
        $resultat = Password::broker('invitations')->reset([
            'email' => mb_strtolower(trim($donnees['email'])),
            'password' => $donnees['password'],
            'password_confirmation' => $request->input('password_confirmation'),
            'token' => $donnees['token'],
            'is_active' => true,
            'joined_at' => null,
        ], function (User $compte, string $motDePasse) use (&$employe) {
            $compte->forceFill([
                'password' => $motDePasse,
                'joined_at' => now(),
                'remember_token' => Str::random(60),
            ])->save();
            $employe = $compte;
        });

        if ($resultat !== Password::PASSWORD_RESET || ! $employe) {
            throw ValidationException::withMessages([
                'email' => 'Ce lien d\'invitation n\'est plus valide, ou il ne correspond pas à ce courriel. Demandez une nouvelle invitation au propriétaire.',
            ]);
        }

        Journal::consigner($employe, ActionJournal::EmployeARejoint, $employe);

        Auth::guard('garage')->login($employe);
        $request->session()->regenerate();
        $employe->forceFill(['last_login_at' => now()])->save();

        return redirect()->route('garage.tableau-de-bord')
            ->with('statut', 'Bienvenue dans l\'équipe ! Votre mot de passe est enregistré.');
    }
}
