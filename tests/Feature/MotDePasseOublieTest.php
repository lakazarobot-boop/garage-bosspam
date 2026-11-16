<?php

namespace Tests\Feature;

use App\Enums\ActionJournal;
use App\Models\Client;
use App\Models\User;
use App\Notifications\Client\ReinitialisationMotDePasseClient;
use App\Notifications\Garage\ReinitialisationMotDePasseGarage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Cahier M4 et modélisation § 7 n° 15 : mot de passe oublié, pour les deux portes. */
class MotDePasseOublieTest extends TestCase
{
    use RefreshDatabase;

    private const NOUVEAU = 'nouveau-mot-de-passe-1';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutDefer();
        Notification::fake();
    }

    public function test_client_actif_lien_recu_puis_mot_de_passe_change(): void
    {
        $client = Client::factory()->actif()->create(['email' => 'lea@exemple.test']);

        $this->post(route('client.mot-de-passe.envoyer'), ['email' => 'LEA@exemple.test'])->assertSessionHas('statut');

        $jeton = null;
        Notification::assertSentTo($client, ReinitialisationMotDePasseClient::class, function ($avis) use (&$jeton, $client) {
            $url = $avis->toMail($client)->actionUrl;
            $jeton = basename(parse_url($url, PHP_URL_PATH));

            return ! str_contains($url, 'lea'); // le courriel n'est pas dans l'adresse du lien
        });

        $this->get(route('client.mot-de-passe.reinitialiser', $jeton))->assertOk();
        $this->post(route('client.mot-de-passe.enregistrer'), [
            'token' => $jeton, 'email' => 'lea@exemple.test',
            'password' => self::NOUVEAU, 'password_confirmation' => self::NOUVEAU,
        ])->assertRedirect(route('client.connexion'));

        $this->assertTrue(Hash::check(self::NOUVEAU, $client->fresh()->password));
        $this->assertDatabaseHas('activity_logs', ['action' => ActionJournal::ClientMotDePasseReinitialise->value, 'user_id' => null]);

        // Le jeton ne sert qu'une fois
        $this->post(route('client.mot-de-passe.enregistrer'), [
            'token' => $jeton, 'email' => 'lea@exemple.test',
            'password' => 'encore-un-autre-1', 'password_confirmation' => 'encore-un-autre-1',
        ])->assertSessionHasErrors('email');
    }

    public function test_aucun_lien_pour_un_compte_inconnu_en_attente_ou_desactive_et_meme_reponse(): void
    {
        $invite = Client::factory()->create();
        $reponses = [];

        foreach (['inconnu@exemple.test', $invite->email] as $courriel) {
            $reponses[] = $this->post(route('client.mot-de-passe.envoyer'), ['email' => $courriel])->getSession()->get('statut');
        }

        Notification::assertNothingSent();
        $this->assertCount(1, array_unique($reponses));
    }

    public function test_personnel_actif_seulement(): void
    {
        $actif = User::factory()->create(['email' => 'paul@garage.test']);
        $inactif = User::factory()->inactif()->create(['email' => 'ex@garage.test']);

        $this->post(route('garage.mot-de-passe.envoyer'), ['email' => 'paul@garage.test']);
        $this->post(route('garage.mot-de-passe.envoyer'), ['email' => 'ex@garage.test']);

        Notification::assertSentTo($actif, ReinitialisationMotDePasseGarage::class);
        Notification::assertNotSentTo($inactif, ReinitialisationMotDePasseGarage::class);
    }

    public function test_personnel_change_son_mot_de_passe(): void
    {
        $employe = User::factory()->create(['email' => 'paul@garage.test']);
        $jeton = app('auth.password')->broker('users')->createToken($employe);

        $this->post(route('garage.mot-de-passe.enregistrer'), [
            'token' => $jeton, 'email' => 'paul@garage.test',
            'password' => self::NOUVEAU, 'password_confirmation' => self::NOUVEAU,
        ])->assertRedirect(route('garage.connexion'));

        $this->assertTrue(Hash::check(self::NOUVEAU, $employe->fresh()->password));
        $this->assertDatabaseHas('activity_logs', ['action' => ActionJournal::PersonnelMotDePasseReinitialise->value, 'user_id' => $employe->id]);
    }

    public function test_un_jeton_client_ne_vaut_pas_pour_le_garage(): void
    {
        $client = Client::factory()->actif()->create(['email' => 'meme@exemple.test']);
        User::factory()->create(['email' => 'meme@exemple.test']);
        $jetonClient = app('auth.password')->broker('clients')->createToken($client);

        $this->post(route('garage.mot-de-passe.enregistrer'), [
            'token' => $jetonClient, 'email' => 'meme@exemple.test',
            'password' => self::NOUVEAU, 'password_confirmation' => self::NOUVEAU,
        ])->assertSessionHasErrors('email');
    }
}
