<?php

namespace Tests\Feature\Garage;

use App\Enums\Permission;
use App\Models\Client;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Modélisation § 5 : chaque droit est vérifié par la route elle-même, pas seulement masqué dans le menu.
 */
class DroitsTest extends TestCase
{
    use RefreshDatabase;

    private const SECTIONS = [
        'a-traiter' => 'rendez_vous',
        'calendrier' => 'calendrier',
        'rendez-vous' => 'rendez_vous',
        'clients' => 'clients',
        'services' => 'services',
        'parametres' => 'parametres',
        'employes' => 'employes',
        'journal' => 'journal',
    ];

    public function test_un_visiteur_est_renvoye_vers_la_connexion_du_garage(): void
    {
        $this->get('/garage')->assertRedirect(route('garage.connexion'));
        $this->get('/garage/parametres')->assertRedirect(route('garage.connexion'));
    }

    public function test_le_proprietaire_atteint_toutes_les_sections(): void
    {
        $this->actingAs(User::factory()->proprietaire()->create(), 'garage');

        foreach (array_keys(self::SECTIONS) as $section) {
            $this->get('/garage/'.$section)->assertOk();
        }
    }

    public function test_un_employe_n_atteint_que_les_sections_cochees(): void
    {
        $employe = User::factory()->avecDroits([Permission::RendezVous, Permission::Calendrier])->create();
        $this->actingAs($employe, 'garage');

        foreach (self::SECTIONS as $section => $capacite) {
            $attendu = in_array($capacite, ['rendez_vous', 'calendrier'], true) ? 200 : 403;
            $this->get('/garage/'.$section)->assertStatus($attendu);
        }
    }

    public function test_un_employe_sans_aucun_droit_ne_voit_que_l_accueil(): void
    {
        $this->actingAs(User::factory()->create(), 'garage');

        $page = $this->get('/garage')->assertOk();
        $page->assertDontSee(route('garage.parametres'), false)
            ->assertDontSee(route('garage.clients'), false)
            ->assertDontSee(route('garage.employes'), false);

        $this->get('/garage/clients')->assertForbidden();
    }

    public function test_le_menu_ne_montre_que_les_sections_permises(): void
    {
        $employe = User::factory()->avecDroits([Permission::Clients])->create();
        $this->actingAs($employe, 'garage');

        $this->get('/garage')
            ->assertSee(route('garage.clients'), false)
            ->assertDontSee(route('garage.services'), false)
            ->assertDontSee(route('garage.journal'), false);
    }

    public function test_les_employes_et_le_journal_restent_au_proprietaire_meme_avec_tous_les_droits(): void
    {
        $employe = User::factory()->avecDroits(Permission::cases())->create();
        $this->actingAs($employe, 'garage');

        $this->get('/garage/employes')->assertForbidden();
        $this->get('/garage/journal')->assertForbidden();
    }

    public function test_un_client_connecte_n_entre_pas_dans_le_tableau_de_bord(): void
    {
        $client = Client::factory()->actif()->create();
        $this->actingAs($client, 'client');

        $this->get('/garage')->assertRedirect(route('garage.connexion'));
        $this->get('/garage/clients')->assertRedirect(route('garage.connexion'));
    }

    public function test_l_espace_client_exige_la_porte_client(): void
    {
        $this->get('/mon-espace')->assertRedirect(route('client.connexion'));

        $this->actingAs(User::factory()->proprietaire()->create(), 'garage');
        $this->get('/mon-espace')->assertRedirect(route('client.connexion'));
    }
}
