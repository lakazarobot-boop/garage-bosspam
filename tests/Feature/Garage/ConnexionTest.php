<?php

namespace Tests\Feature\Garage;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ConnexionTest extends TestCase
{
    use RefreshDatabase;

    public function test_le_proprietaire_se_connecte_et_arrive_sur_son_tableau_de_bord(): void
    {
        $proprietaire = User::factory()->proprietaire()->create(['email' => 'proprio@exemple.test']);

        $this->post('/garage/connexion', ['email' => 'proprio@exemple.test', 'password' => 'password'])
            ->assertRedirect(route('garage.tableau-de-bord'));

        $this->assertAuthenticatedAs($proprietaire, 'garage');
        $this->assertNotNull($proprietaire->fresh()->last_login_at);
        $this->get('/garage')->assertOk()->assertSee('Bonjour', false);
    }

    public function test_un_mauvais_mot_de_passe_est_refuse_en_francais(): void
    {
        User::factory()->proprietaire()->create(['email' => 'proprio@exemple.test']);

        $this->from('/garage/connexion')
            ->post('/garage/connexion', ['email' => 'proprio@exemple.test', 'password' => 'faux'])
            ->assertRedirect('/garage/connexion')
            ->assertSessionHasErrors(['email' => 'Ces identifiants ne correspondent à aucun compte actif.']);

        $this->assertGuest('garage');
    }

    public function test_un_employe_desactive_ne_peut_pas_se_connecter(): void
    {
        User::factory()->inactif()->create(['email' => 'parti@exemple.test']);

        $this->post('/garage/connexion', ['email' => 'parti@exemple.test', 'password' => 'password'])
            ->assertSessionHasErrors('email');

        $this->assertGuest('garage');
    }

    public function test_un_employe_desactive_pendant_sa_session_est_deconnecte(): void
    {
        $employe = User::factory()->create();
        $this->actingAs($employe, 'garage');

        $employe->forceFill(['is_active' => false])->save();

        $this->get('/garage')->assertRedirect(route('garage.connexion'));
        $this->assertGuest('garage');
    }

    public function test_les_tentatives_sont_limitees_a_cinq(): void
    {
        User::factory()->proprietaire()->create(['email' => 'proprio@exemple.test']);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/garage/connexion', ['email' => 'proprio@exemple.test', 'password' => 'faux']);
        }

        $this->post('/garage/connexion', ['email' => 'proprio@exemple.test', 'password' => 'password'])
            ->assertSessionHasErrors(['email' => 'Trop de tentatives de connexion. Réessayez dans 15 minute(s).']);

        $this->assertGuest('garage');
    }

    public function test_la_deconnexion_ferme_la_session(): void
    {
        $this->actingAs(User::factory()->proprietaire()->create(), 'garage');

        $this->post('/garage/deconnexion')->assertRedirect(route('garage.connexion'));
        $this->assertGuest('garage');
    }
}
