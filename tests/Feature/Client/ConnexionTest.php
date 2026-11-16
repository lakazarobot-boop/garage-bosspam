<?php

namespace Tests\Feature\Client;

use App\Enums\StatutClient;
use App\Models\Client;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Cahier M4 : connexion du client par courriel + mot de passe. */
class ConnexionTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_client_actif_se_connecte(): void
    {
        $client = Client::factory()->actif()->create(['email' => 'marc@exemple.test']);

        $this->post(route('client.connexion.store'), ['email' => 'Marc@Exemple.test', 'password' => 'password'])
            ->assertRedirect(route('client.espace'));

        $this->assertAuthenticatedAs($client, 'client');
        $this->assertNotNull($client->fresh()->last_login_at);
        $this->get(route('client.espace'))->assertOk()->assertSee('Bonjour '.$client->first_name);
    }

    public function test_un_compte_en_attente_ou_desactive_ne_se_connecte_pas(): void
    {
        $desactive = Client::factory()->actif()->create(['status' => StatutClient::Desactive]);
        $this->post(route('client.connexion.store'), ['email' => $desactive->email, 'password' => 'password'])->assertSessionHasErrors('email');

        $invite = Client::factory()->create();
        $this->post(route('client.connexion.store'), ['email' => $invite->email, 'password' => ''])->assertSessionHasErrors('password');

        $this->assertGuest('client');
    }

    public function test_un_client_desactive_pendant_sa_session_est_deconnecte(): void
    {
        $client = Client::factory()->actif()->create();
        $this->actingAs($client, 'client');
        $this->get(route('client.espace'))->assertOk();

        $client->forceFill(['status' => StatutClient::Desactive])->save();

        $this->get(route('client.espace'))->assertRedirect(route('client.connexion'));
        $this->assertGuest('client');
    }

    public function test_cinq_essais_puis_attente(): void
    {
        $client = Client::factory()->actif()->create();

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('client.connexion.store'), ['email' => $client->email, 'password' => 'mauvais-'.$i]);
        }

        $this->post(route('client.connexion.store'), ['email' => $client->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest('client');
    }

    public function test_deconnexion(): void
    {
        $this->actingAs(Client::factory()->actif()->create(), 'client');

        $this->post(route('client.deconnexion'))->assertRedirect(route('client.connexion'));
        $this->assertGuest('client');
    }

    public function test_un_client_connecte_qui_revient_sur_activer_va_dans_son_espace(): void
    {
        $this->actingAs(Client::factory()->actif()->create(), 'client');

        $this->get(route('client.activer'))->assertRedirect(route('client.espace'));
        $this->get(route('client.connexion'))->assertRedirect(route('client.espace'));
    }
}
