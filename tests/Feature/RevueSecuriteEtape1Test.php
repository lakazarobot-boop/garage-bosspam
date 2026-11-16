<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Models\Client;
use App\Models\User;
use App\Notifications\Client\ReinitialisationMotDePasseClient;
use App\Notifications\Garage\InvitationEmploye;
use App\Notifications\Garage\ReinitialisationMotDePasseGarage;
use App\Support\Porte;
use Database\Seeders\EmployeDemoSeeder;
use Database\Seeders\ProprietaireSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Non-régression des 8 défauts relevés par la relecture de Pat sur l'étape 1 (2026-11-16).
 * Chaque test vérifie le comportement CORRIGÉ.
 */
class RevueSecuriteEtape1Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutDefer();
    }

    /** n° 1 — un en-tête Host forgé ne change pas l'adresse des liens envoyés par courriel. */
    public function test_les_liens_de_reinitialisation_partent_toujours_d_app_url(): void
    {
        Notification::fake();
        $client = Client::factory()->actif()->create(['email' => 'victime@exemple.test']);
        $proprietaire = User::factory()->proprietaire()->create(['email' => 'boss@garage.test']);

        $this->post('http://attaquant.example/mot-de-passe-oublie', ['email' => 'victime@exemple.test']);
        $this->post('http://attaquant.example/garage/mot-de-passe-oublie', ['email' => 'boss@garage.test']);

        $racine = rtrim(config('app.url'), '/').'/';
        Notification::assertSentTo($client, ReinitialisationMotDePasseClient::class,
            fn ($avis) => str_starts_with($avis->toMail($client)->actionUrl, $racine));
        Notification::assertSentTo($proprietaire, ReinitialisationMotDePasseGarage::class,
            fn ($avis) => str_starts_with($avis->toMail($proprietaire)->actionUrl, $racine));
    }

    /** n° 2 — sur une base neuve, le propriétaire et l'employé de démonstration ont « rejoint ». */
    public function test_les_comptes_semes_n_attendent_pas_d_invitation(): void
    {
        $avant = [$_SERVER['OWNER_EMAIL'] ?? null, $_SERVER['OWNER_PASSWORD'] ?? null, $_SERVER['EMPLOYE_DEMO_PASSWORD'] ?? null];
        $_SERVER['OWNER_EMAIL'] = 'proprio.test@garage.test';
        $_SERVER['OWNER_PASSWORD'] = 'mot-de-passe-de-test-123';
        $_SERVER['EMPLOYE_DEMO_PASSWORD'] = 'mot-de-passe-de-test-456';

        try {
            $this->seed([ProprietaireSeeder::class, EmployeDemoSeeder::class]);
        } finally {
            [$_SERVER['OWNER_EMAIL'], $_SERVER['OWNER_PASSWORD'], $_SERVER['EMPLOYE_DEMO_PASSWORD']] = $avant;
        }

        $this->assertSame(0, User::whereNull('joined_at')->count());
        $this->actingAs(User::where('email', 'proprio.test@garage.test')->sole(), 'garage')
            ->get(route('garage.employes'))
            ->assertDontSee('Invitation envoyée')
            ->assertDontSee('Renvoyer l&#039;invitation', false);
    }

    /** n° 3 — la page demandée avant connexion n'est suivie que si elle appartient à la même porte. */
    public function test_la_page_demandee_ne_traverse_pas_les_portes(): void
    {
        $client = Client::factory()->actif()->create();
        $this->get('/garage/clients')->assertRedirect(route('garage.connexion'));
        $this->post(route('client.connexion.store'), ['email' => $client->email, 'password' => 'password'])
            ->assertRedirect(route('client.espace'));

        $employe = User::factory()->avecDroits([Permission::Clients])->create();
        $this->get('/garage/clients')->assertRedirect(route('garage.connexion'));
        $this->post(route('garage.connexion.store'), ['email' => $employe->email, 'password' => 'password'])
            ->assertRedirect('/garage/clients');
    }

    /** n° 4 — se déconnecter d'une porte laisse l'autre ouverte. */
    public function test_se_deconnecter_d_une_porte_laisse_l_autre_ouverte(): void
    {
        $proprietaire = User::factory()->proprietaire()->create();
        $client = Client::factory()->actif()->create();
        $this->actingAs($proprietaire, 'garage')->actingAs($client, 'client');

        $this->post(route('client.deconnexion'))->assertRedirect(route('client.connexion'));
        $this->assertGuest('client');
        $this->get(route('garage.tableau-de-bord'))->assertOk();
        $this->assertAuthenticatedAs($proprietaire, 'garage');
    }

    /** n° 5 — un changement de mot de passe ferme les sessions déjà ouvertes, des deux côtés. */
    public function test_changer_de_mot_de_passe_ferme_les_autres_sessions(): void
    {
        $client = Client::factory()->actif()->create();
        $this->actingAs($client, 'client')->get(route('client.espace'))->assertOk();
        $client->forceFill(['password' => 'un-tout-nouveau-mot-de-passe'])->save();
        $this->get(route('client.espace'))->assertRedirect(route('client.connexion'));
        $this->assertGuest('client');

        $employe = User::factory()->create();
        $this->actingAs($employe, 'garage')->get(route('garage.tableau-de-bord'))->assertOk();
        $employe->forceFill(['password' => 'un-tout-nouveau-mot-de-passe'])->save();
        $this->get(route('garage.tableau-de-bord'))->assertRedirect(route('garage.connexion'));
        $this->assertGuest('garage');
    }

    /** n° 6 — un employé invité qui n'a jamais rejoint ne peut pas passer par « mot de passe oublié ». */
    public function test_l_invitation_ne_se_contourne_pas_par_le_mot_de_passe_oublie(): void
    {
        Notification::fake();
        $invite = User::factory()->invite()->create(['email' => 'invite@garage.test']);

        $this->post(route('garage.mot-de-passe.envoyer'), ['email' => 'invite@garage.test'])->assertSessionHas('statut');

        Notification::assertNothingSentTo($invite);
        $this->get(route('garage.mot-de-passe.demande'))->assertSee("renvoyer l'invitation", false);
    }

    /** n° 7 — corriger le courriel d'un employé invité lui envoie une invitation valable à la nouvelle adresse. */
    public function test_corriger_le_courriel_d_un_invite_renvoie_une_invitation_valable(): void
    {
        Notification::fake();
        $proprietaire = User::factory()->proprietaire()->create();
        $invite = User::factory()->invite()->create(['name' => 'Karim Diallo', 'email' => 'karim@mauvaise.test']);
        app('auth.password')->broker('invitations')->createToken($invite);

        $this->actingAs($proprietaire, 'garage')->put(route('garage.employes.update', $invite), [
            'name' => 'Karim Diallo', 'email' => 'karim@garage.test', 'droits' => [], 'receives_emails' => '1',
        ])->assertSessionHas('statut');

        $this->assertDatabaseMissing('user_invitation_tokens', ['email' => 'karim@mauvaise.test']);
        $jeton = null;
        Notification::assertSentTo($invite, InvitationEmploye::class, function ($avis) use (&$jeton, $invite) {
            $jeton = basename(parse_url($avis->toMail($invite->fresh())->actionUrl, PHP_URL_PATH));

            return true;
        });

        auth('garage')->logout();
        $this->post(route('garage.invitation.accepter'), [
            'token' => $jeton, 'email' => 'karim@garage.test',
            'password' => 'mot-de-passe-karim', 'password_confirmation' => 'mot-de-passe-karim',
        ])->assertRedirect(route('garage.tableau-de-bord'));
    }

    /** n° 8 — un prénom avec apostrophe n'est échappé qu'une fois. */
    public function test_le_prenom_n_est_pas_echappe_deux_fois(): void
    {
        $client = Client::factory()->create(['first_name' => "Jo'Anne"]);
        $code = $client->attribuerCodeAcces();
        $this->post(route('client.activer.code'), ['code' => $code]);

        $this->get(route('client.activer.compte'))
            ->assertSee('Bonjour Jo&#039;Anne !', false)
            ->assertDontSee('&amp;#039;', false);
    }

    /** « À vérifier » n° 3 — les erreurs d'envoi écrites au journal du serveur ne gardent aucun courriel. */
    public function test_les_journaux_du_serveur_ne_gardent_pas_les_courriels(): void
    {
        $this->assertSame(
            'Expected response code 250 but got 550, with message "550 5.1.1 <[courriel]>: Recipient address rejected"',
            Porte::sansCourriel('Expected response code 250 but got 550, with message "550 5.1.1 <julie@exemple.test>: Recipient address rejected"'),
        );
        $this->assertSame(0, DB::table('activity_logs')->count());
    }
}
