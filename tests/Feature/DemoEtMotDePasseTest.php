<?php

namespace Tests\Feature;

use App\Models\ServiceRequest;
use App\Notifications\Client\AccuseDemande;
use App\Providers\AppServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Démo sur test.afskills.com (étape 7a) : porte commune, « noindex », courriels vers une seule boîte, sujet « [Démo] ».
 * Et l'œil des champs de mot de passe (demande du créateur, 2026-11-18).
 */
class DemoEtMotDePasseTest extends TestCase
{
    use RefreshDatabase;

    public function test_sans_reglage_le_site_passe_tel_quel(): void
    {
        $this->get('/')->assertOk()->assertHeaderMissing('X-Robots-Tag');
    }

    public function test_la_demo_demande_le_mot_de_passe_commun_et_n_est_jamais_indexee(): void
    {
        config(['garage.demo.utilisateur' => 'demo', 'garage.demo.mot_de_passe' => 'porte-commune-123']);

        $this->get('/')->assertUnauthorized()->assertHeader('WWW-Authenticate', 'Basic realm="Demo Garage Boss PAM", charset="UTF-8"')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive')->assertSee('Démonstration privée');
        $this->get('/', $this->basique('demo', 'mauvais'))->assertUnauthorized();
        $this->get('/', $this->basique('autre', 'porte-commune-123'))->assertUnauthorized();
        $this->get('/connexion', $this->basique('demo', 'porte-commune-123'))->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');

        // La porte commune n'ouvre que le site : l'espace client exige toujours sa propre connexion.
        $this->get('/mon-espace', $this->basique('demo', 'porte-commune-123'))->assertRedirect(route('client.connexion'));
    }

    public function test_en_demo_tous_les_courriels_vont_a_une_seule_boite_avec_le_sujet_marque(): void
    {
        $this->app['env'] = 'demo';
        config(['garage.demo.courriels_vers' => 'boite-demo@exemple.test', 'mail.default' => 'array']);
        (new AppServiceProvider($this->app))->boot();

        Notification::route('mail', 'client.fictif@garagebosspam.test')->notify(new AccuseDemande($this->demande()));

        $envoyes = Mail::mailer('array')->getSymfonyTransport()->messages();
        $this->assertCount(1, $envoyes);
        $courriel = $envoyes->first()->getOriginalMessage();
        $this->assertSame(['boite-demo@exemple.test'], array_map(fn ($a) => $a->getAddress(), $courriel->getTo()));
        $this->assertStringStartsWith('[Démo] Demande reçue', $courriel->getSubject());
    }

    public function test_jamais_de_redirection_des_courriels_en_production(): void
    {
        $this->app['env'] = 'production';
        config(['garage.demo.courriels_vers' => 'boite-demo@exemple.test', 'mail.default' => 'array']);
        (new AppServiceProvider($this->app))->boot();

        Notification::route('mail', 'vrai.client@exemple.test')->notify(new AccuseDemande($this->demande()));

        $courriel = Mail::mailer('array')->getSymfonyTransport()->messages()->first()->getOriginalMessage();
        $this->assertSame(['vrai.client@exemple.test'], array_map(fn ($a) => $a->getAddress(), $courriel->getTo()));
        $this->assertStringStartsNotWith('[Démo]', $courriel->getSubject());
    }

    public function test_chaque_champ_de_mot_de_passe_a_son_oeil(): void
    {
        foreach (['/connexion' => ['Mot de passe'], '/garage/connexion' => ['Mot de passe']] as $page => $libelles) {
            $reponse = $this->get($page)->assertOk();
            foreach ($libelles as $libelle) {
                $reponse->assertSee('aria-label="Afficher en clair : '.$libelle.'"', false)
                    ->assertSee('x-bind:type="visible ? \'text\' : \'password\'"', false)
                    ->assertSee('aria-controls="champ-password"', false);
            }
            // Masqué par défaut : sans JavaScript, le champ reste un mot de passe.
            $reponse->assertSee('type="password"', false);
        }
    }

    /** @return array<string, string> */
    private function basique(string $utilisateur, string $motDePasse): array
    {
        return ['Authorization' => 'Basic '.base64_encode($utilisateur.':'.$motDePasse)];
    }

    private function demande(): ServiceRequest
    {
        $demande = new ServiceRequest;
        $demande->forceFill(['first_name' => 'Léa', 'last_name' => 'Fictive', 'email' => 'client.fictif@garagebosspam.test', 'phone' => '514-555-0100',
            'city' => 'Montréal', 'consent_at' => now(), 'privacy_policy_version' => 'v1', 'status' => 'nouvelle', 'last_exchange_at' => now()])->save();

        return $demande;
    }
}
