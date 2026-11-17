<?php

namespace Tests\Feature\Public;

use Tests\TestCase;

class AccueilTest extends TestCase
{
    public function test_l_accueil_affiche_ses_sections_et_mene_aux_bonnes_pages(): void
    {
        $reponse = $this->get('/');

        $reponse->assertOk()
            ->assertSee('Mécanique automobile', false)
            ->assertSee('Pourquoi choisir', false)
            ->assertSee('Estimation intelligente', false)
            ->assertSee('J\'ai reçu mon code', false)
            ->assertSee(route('demande'), false)
            ->assertSee(route('client.activer'), false)
            ->assertSee(route('client.connexion'), false)
            ->assertSee('lang="fr-CA"', false);
    }

    public function test_l_accueil_n_utilise_aucune_police_d_un_tiers(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertDontSee('fonts.googleapis.com', false)
            ->assertDontSee('fonts.bunny.net', false);
    }

    public function test_chaque_lien_de_l_accueil_mene_a_une_page_existante(): void
    {
        // Étape 3 : le formulaire de demande existe ; étape 6 : la politique de confidentialité est rédigée, avec les
        // durées de config/conservation.php (la politique dit ce que le code fait).
        $this->get('/demande')->assertOk()->assertSee('Envoyer ma demande', false);
        $this->get('/confidentialite')->assertOk()->assertDontSee('En construction', false)
            ->assertSee('Politique de confidentialité')->assertSee(config('garage.politique_version'))
            ->assertSee(config('conservation.compte_inactif_mois').' mois sans aucune activité')
            ->assertSee('Commission d\'accès à l\'information', false);

        // Étape 1 : activation et connexion du client sont de vraies pages.
        $this->get('/activer')->assertOk()->assertSee('Code d&#039;activation', false);
        $this->get('/connexion')->assertOk()->assertSee('Mot de passe oublié', false);
    }
}
