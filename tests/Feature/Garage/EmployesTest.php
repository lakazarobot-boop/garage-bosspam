<?php

namespace Tests\Feature\Garage;

use App\Enums\ActionJournal;
use App\Enums\Permission;
use App\Models\ActivityLog;
use App\Models\User;
use App\Notifications\Garage\InvitationEmploye;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Cahier M11 : le propriétaire invite un employé et coche ses droits. */
class EmployesTest extends TestCase
{
    use RefreshDatabase;

    private User $proprietaire;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutDefer();
        Notification::fake();
        $this->proprietaire = User::factory()->proprietaire()->create(['name' => 'Patrick Boss']);
    }

    private function inviter(array $donnees = []): User
    {
        $this->actingAs($this->proprietaire, 'garage')
            ->post(route('garage.employes.store'), $donnees + [
                'name' => 'Karim Diallo',
                'email' => 'Karim@Garage.test',
                'droits' => ['clients', 'calendrier'],
                'receives_emails' => '1',
            ])->assertRedirect(route('garage.employes'));

        return User::where('email', 'karim@garage.test')->sole();
    }

    public function test_inviter_un_employe_avec_ses_droits(): void
    {
        $employe = $this->inviter();

        $this->assertFalse($employe->estProprietaire());
        $this->assertNull($employe->joined_at);
        $this->assertNotNull($employe->invited_at);
        $this->assertEquals([Permission::Clients, Permission::Calendrier], $employe->droitsCoches());
        $this->assertMatchesRegularExpression('/^EMP-[0-9A-Z]{6}$/', $employe->ref);
        Notification::assertSentTo($employe, InvitationEmploye::class);
        $this->assertDatabaseHas('activity_logs', ['action' => ActionJournal::EmployeInvite->value, 'subject_id' => $employe->id]);
    }

    public function test_l_employe_accepte_l_invitation_et_entre(): void
    {
        $employe = $this->inviter();
        $jeton = null;
        Notification::assertSentTo($employe, InvitationEmploye::class, function ($avis) use (&$jeton, $employe) {
            $jeton = basename(parse_url($avis->toMail($employe)->actionUrl, PHP_URL_PATH));

            return true;
        });

        auth('garage')->logout();
        $this->get(route('garage.invitation', $jeton))->assertOk();
        $this->post(route('garage.invitation.accepter'), [
            'token' => $jeton, 'email' => 'karim@garage.test',
            'password' => 'mot-de-passe-karim', 'password_confirmation' => 'mot-de-passe-karim',
        ])->assertRedirect(route('garage.tableau-de-bord'));

        $employe->refresh();
        $this->assertNotNull($employe->joined_at);
        $this->assertTrue(Hash::check('mot-de-passe-karim', $employe->password));
        $this->assertAuthenticatedAs($employe, 'garage');
        $this->get(route('garage.clients'))->assertOk();
        $this->get(route('garage.parametres'))->assertForbidden();

        // Le lien ne sert qu'une fois
        auth('garage')->logout();
        $this->post(route('garage.invitation.accepter'), [
            'token' => $jeton, 'email' => 'karim@garage.test',
            'password' => 'autre-mot-de-passe', 'password_confirmation' => 'autre-mot-de-passe',
        ])->assertSessionHasErrors('email');
    }

    public function test_un_jeton_d_invitation_ne_sert_pas_au_mot_de_passe_oublie_et_inversement(): void
    {
        $employe = $this->inviter();
        $jetonInvitation = app('auth.password')->broker('invitations')->createToken($employe);
        auth('garage')->logout();

        $this->post(route('garage.mot-de-passe.enregistrer'), [
            'token' => $jetonInvitation, 'email' => 'karim@garage.test',
            'password' => 'mot-de-passe-karim', 'password_confirmation' => 'mot-de-passe-karim',
        ])->assertSessionHasErrors('email');

        $jetonOubli = app('auth.password')->broker('users')->createToken($this->proprietaire);
        $this->post(route('garage.invitation.accepter'), [
            'token' => $jetonOubli, 'email' => $this->proprietaire->email,
            'password' => 'mot-de-passe-pirate', 'password_confirmation' => 'mot-de-passe-pirate',
        ])->assertSessionHasErrors('email');
    }

    public function test_un_employe_qui_a_deja_rejoint_ne_peut_pas_reutiliser_une_invitation(): void
    {
        $employe = User::factory()->create(['email' => 'ancien@garage.test']);
        $jeton = app('auth.password')->broker('invitations')->createToken($employe);

        $this->post(route('garage.invitation.accepter'), [
            'token' => $jeton, 'email' => 'ancien@garage.test',
            'password' => 'mot-de-passe-pirate', 'password_confirmation' => 'mot-de-passe-pirate',
        ])->assertSessionHasErrors('email');
    }

    public function test_modifier_les_droits_est_journalise(): void
    {
        $employe = $this->inviter();

        $this->put(route('garage.employes.update', $employe), [
            'name' => 'Karim Diallo',
            'email' => 'karim@garage.test',
            'droits' => ['clients', 'parametres'],
            'receives_emails' => '1',
        ])->assertRedirect(route('garage.employes'));

        $this->assertEquals([Permission::Clients, Permission::Parametres], $employe->fresh()->droitsCoches());
        $entree = ActivityLog::where('action', ActionJournal::EmployeModifie->value)->sole();
        $this->assertSame(['parametres'], $entree->details['droits_ajoutes']);
        $this->assertSame(['calendrier'], $entree->details['droits_retires']);
    }

    public function test_desactiver_coupe_l_acces_tout_de_suite(): void
    {
        $employe = User::factory()->avecDroits([Permission::Clients])->create();

        $this->actingAs($this->proprietaire, 'garage')->post(route('garage.employes.desactiver', $employe));
        $this->assertFalse($employe->fresh()->is_active);

        $this->actingAs($employe->fresh(), 'garage');
        $this->get(route('garage.clients'))->assertRedirect(route('garage.connexion'));

        $this->actingAs($this->proprietaire, 'garage')->post(route('garage.employes.reactiver', $employe));
        $this->assertTrue($employe->fresh()->is_active);
        $this->assertEquals([Permission::Clients], $employe->fresh()->droitsCoches()); // droits conservés
    }

    public function test_le_compte_du_proprietaire_ne_se_modifie_pas_ici(): void
    {
        $autre = User::factory()->proprietaire()->create();
        $this->actingAs($this->proprietaire, 'garage');

        $this->get(route('garage.employes.edit', $autre))->assertForbidden();
        $this->post(route('garage.employes.desactiver', $autre))->assertForbidden();
        $this->assertTrue($autre->fresh()->is_active);
    }

    public function test_un_employe_ne_gere_pas_l_equipe_meme_avec_tous_les_droits(): void
    {
        $employe = User::factory()->avecDroits(Permission::cases())->create();
        $collegue = User::factory()->create();
        $this->actingAs($employe, 'garage');

        $this->get(route('garage.employes.create'))->assertForbidden();
        $this->post(route('garage.employes.store'), ['name' => 'X', 'email' => 'x@garage.test'])->assertForbidden();
        $this->put(route('garage.employes.update', $collegue), ['name' => 'X', 'email' => 'x@garage.test', 'droits' => ['parametres']])->assertForbidden();
        $this->post(route('garage.employes.desactiver', $collegue))->assertForbidden();
    }

    public function test_un_droit_inconnu_est_refuse(): void
    {
        $this->actingAs($this->proprietaire, 'garage')
            ->post(route('garage.employes.store'), ['name' => 'X', 'email' => 'x@garage.test', 'droits' => ['employes']])
            ->assertSessionHasErrors('droits.0');

        $this->assertDatabaseMissing('users', ['email' => 'x@garage.test']);
    }
}
