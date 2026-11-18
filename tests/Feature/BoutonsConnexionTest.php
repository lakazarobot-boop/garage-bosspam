<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Deux portes visibles sur le site public (demande du créateur, 2026-11-18) : « Espace client » ET « Espace garage »
 * dans l'en-tête et le pied de page ; les deux pages de connexion renvoient l'une vers l'autre.
 */
class BoutonsConnexionTest extends TestCase
{
    use RefreshDatabase;

    public function test_l_en_tete_public_a_les_deux_portes(): void
    {
        foreach (['/', '/demande', '/confidentialite', '/connexion'] as $page) {
            $reponse = $this->get($page)->assertOk();

            $reponse->assertSee('href="'.route('client.connexion').'" aria-label="Espace client"', false)
                ->assertSee('href="'.route('garage.connexion').'" aria-label="Espace garage"', false);
        }
    }

    public function test_le_pied_de_page_mene_aussi_au_garage(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('href="'.route('garage.connexion').'">Espace garage</a>', false)
            ->assertSee('href="'.route('client.connexion').'">Espace client</a>', false);
    }

    public function test_les_deux_pages_de_connexion_se_renvoient_l_une_a_l_autre(): void
    {
        $this->get(route('client.connexion'))->assertOk()
            ->assertSeeInOrder(['Vous travaillez au garage ?', 'href="'.route('garage.connexion').'"'], false);

        $this->get(route('garage.connexion'))->assertOk()
            ->assertSeeInOrder(['Vous êtes client du garage ?', 'href="'.route('client.connexion').'"'], false);
    }

    public function test_un_membre_du_garage_deja_connecte_va_droit_au_tableau_de_bord(): void
    {
        $proprietaire = User::factory()->create();

        $this->actingAs($proprietaire, 'garage')->get(route('garage.connexion'))->assertRedirect();
    }
}
