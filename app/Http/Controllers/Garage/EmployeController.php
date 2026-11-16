<?php

namespace App\Http\Controllers\Garage;

use App\Enums\ActionJournal;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\Garage\EmployeRequest;
use App\Models\User;
use App\Notifications\Garage\InvitationEmploye;
use App\Support\Journal;
use App\Support\Porte;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

use function Illuminate\Support\defer;

/**
 * Employés et droits (cahier M11) : propriétaire seulement (capacité « employes »).
 * Le compte du propriétaire n'est jamais modifiable ici.
 */
class EmployeController extends Controller
{
    public function index(): View
    {
        $equipe = User::query()
            ->with('droits')
            ->orderByRaw('role = ? desc', [Role::Proprietaire->value])
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get();

        return view('garage.employes.index', compact('equipe'));
    }

    public function create(): View
    {
        return view('garage.employes.create', ['employe' => new User(['receives_emails' => true])]);
    }

    public function store(EmployeRequest $request): RedirectResponse
    {
        $auteur = $request->user('garage');

        $employe = new User($request->safe()->only(['name', 'email', 'receives_emails']));
        $employe->forceFill([
            // Mot de passe inconnu de tous : l'employé choisit le sien par le lien d'invitation.
            'password' => Str::random(64),
            'role' => Role::Employe,
            'is_active' => true,
            'invited_at' => now(),
            'joined_at' => null,
        ])->save();

        [$ajoutes] = $employe->synchroniserDroits($request->droitsCoches());
        Journal::consigner($auteur, ActionJournal::EmployeInvite, $employe, ['droits_ajoutes' => $ajoutes]);
        $this->envoyerInvitation($employe, $auteur);

        return redirect()->route('garage.employes')
            ->with('statut', 'Invitation envoyée à '.$employe->email.'. Le lien est valide 7 jours.');
    }

    public function edit(User $employe): View
    {
        $this->refuserSiProprietaire($employe);
        $employe->load('droits');

        return view('garage.employes.edit', compact('employe'));
    }

    public function update(EmployeRequest $request, User $employe): RedirectResponse
    {
        $this->refuserSiProprietaire($employe);

        $ancienCourriel = $employe->email;
        $employe->fill($request->safe()->only(['name', 'email', 'receives_emails']));
        $champs = array_map(fn ($c) => EmployeRequest::LIBELLES[$c] ?? $c, array_keys($employe->getDirty()));
        $courrielChange = $employe->isDirty('email');
        $employe->save();

        [$ajoutes, $retires] = $employe->synchroniserDroits($request->droitsCoches());

        if ($champs || $ajoutes || $retires) {
            Journal::consigner($request->user('garage'), ActionJournal::EmployeModifie, $employe, array_filter([
                'champs' => $champs,
                'droits_ajoutes' => $ajoutes,
                'droits_retires' => $retires,
            ]));
        }

        // Le jeton d'invitation est rangé sous l'ancien courriel : il ne servirait plus. On le jette et,
        // si l'employé n'a pas encore rejoint, on lui envoie une invitation à la bonne adresse (revue Pat).
        if ($courrielChange) {
            DB::table('user_invitation_tokens')->where('email', $ancienCourriel)->delete();

            if ($employe->is_active && ! $employe->aRejoint()) {
                $employe->forceFill(['invited_at' => now()])->save();
                Journal::consigner($request->user('garage'), ActionJournal::EmployeInvitationRenvoyee, $employe);
                $this->envoyerInvitation($employe, $request->user('garage'));

                return redirect()->route('garage.employes')
                    ->with('statut', 'Compte de '.$employe->name.' enregistré. Nouvelle invitation envoyée à '.$employe->email.'.');
            }
        }

        return redirect()->route('garage.employes')->with('statut', 'Compte de '.$employe->name.' enregistré.');
    }

    public function renvoyerInvitation(Request $request, User $employe): RedirectResponse
    {
        $this->refuserSiProprietaire($employe);

        if ($employe->aRejoint() || ! $employe->is_active) {
            return back()->with('erreur', 'Cet employé n\'attend pas d\'invitation.');
        }

        $employe->forceFill(['invited_at' => now()])->save();
        Journal::consigner($request->user('garage'), ActionJournal::EmployeInvitationRenvoyee, $employe);
        $this->envoyerInvitation($employe, $request->user('garage'));

        return back()->with('statut', 'Nouvelle invitation envoyée à '.$employe->email.'. L\'ancien lien ne fonctionne plus.');
    }

    public function desactiver(Request $request, User $employe): RedirectResponse
    {
        $this->refuserSiProprietaire($employe);

        if ($employe->is_active) {
            $employe->forceFill(['is_active' => false, 'deactivated_at' => now()])->save();
            Password::broker('invitations')->deleteToken($employe);
            Journal::consigner($request->user('garage'), ActionJournal::EmployeDesactive, $employe);
        }

        return back()->with('statut', 'Accès de '.$employe->name.' désactivé : il est déconnecté dès sa prochaine action.');
    }

    public function reactiver(Request $request, User $employe): RedirectResponse
    {
        $this->refuserSiProprietaire($employe);

        if (! $employe->is_active) {
            $employe->forceFill(['is_active' => true, 'deactivated_at' => null])->save();
            Journal::consigner($request->user('garage'), ActionJournal::EmployeReactive, $employe);
        }

        return back()->with('statut', 'Accès de '.$employe->name.' réactivé.');
    }

    private function envoyerInvitation(User $employe, User $invitant): void
    {
        // Le jeton est créé maintenant (l'ancien est remplacé) ; le courriel part après la réponse.
        $jeton = Password::broker('invitations')->createToken($employe);
        $nomInvitant = $invitant->name;

        defer(function () use ($employe, $jeton, $nomInvitant) {
            try {
                $employe->notify(new InvitationEmploye($jeton, $nomInvitant));
            } catch (Throwable $erreur) {
                Log::error('Invitation d\'employé non partie', ['employe' => $employe->ref, 'erreur' => Porte::sansCourriel($erreur->getMessage())]);
            }
        });
    }

    private function refuserSiProprietaire(User $employe): void
    {
        abort_if($employe->estProprietaire(), 403, 'Le compte du propriétaire ne se modifie pas ici.');
    }
}
