<?php

namespace Tests\Feature;

use App\Models\ServiceRequest;
use App\Notifications\Client\AccuseDemande;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Site d'essai (test.afskills.com) : ouvert à tous mais jamais référencé tant que SITE_INDEXABLE est faux ; accès
 * privé facultatif (identifiant et mot de passe communs) ; rien d'autre ne change par rapport au site final (aucun
 * mode « démo »). Et l'œil des champs de mot de passe (2026-11-18).
 */
class AccesPriveEtMotDePasseTest extends TestCase
{
    use RefreshDatabase;

    public function test_sans_reglage_le_site_est_ouvert_mais_jamais_reference(): void
    {
        config(['garage.indexable' => false, 'garage.acces_prive.mot_de_passe' => null]);

        $this->get('/')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');
        $this->get('/connexion')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');
        $this->get('/page-inconnue')->assertNotFound()->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');
    }

    public function test_au_transfert_le_site_du_client_est_reference(): void
    {
        config(['garage.indexable' => true, 'garage.acces_prive.mot_de_passe' => null]);

        $this->get('/')->assertOk()->assertHeaderMissing('X-Robots-Tag');
    }

    public function test_l_acces_prive_reste_jamais_reference_meme_si_indexable(): void
    {
        config(['garage.indexable' => true, 'garage.acces_prive.mot_de_passe' => 'porte-commune-123']);

        $this->get('/')->assertUnauthorized()->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');
    }

    public function test_site_prive_identifiant_et_mot_de_passe_communs_jamais_indexe(): void
    {
        config(['garage.acces_prive.utilisateur' => 'garage', 'garage.acces_prive.mot_de_passe' => 'porte-commune-123']);

        $this->get('/')->assertUnauthorized()->assertHeader('WWW-Authenticate', 'Basic realm="Garage Boss PAM", charset="UTF-8"')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive')->assertSee('Site privé');
        $this->get('/', $this->basique('garage', 'mauvais'))->assertUnauthorized();
        $this->get('/', $this->basique('autre', 'porte-commune-123'))->assertUnauthorized();
        $this->get('/connexion', $this->basique('garage', 'porte-commune-123'))->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');

        // La porte commune n'ouvre que le site : l'espace client exige toujours sa propre connexion.
        $this->get('/mon-espace', $this->basique('garage', 'porte-commune-123'))->assertRedirect(route('client.connexion'));
    }

    public function test_les_courriels_partent_aux_vraies_adresses_sans_mention_d_essai(): void
    {
        config(['mail.default' => 'array']);

        Notification::route('mail', 'visiteur@exemple.test')->notify(new AccuseDemande($this->demande()));

        $courriel = Mail::mailer('array')->getSymfonyTransport()->messages()->first()->getOriginalMessage();
        $this->assertSame(['visiteur@exemple.test'], array_map(fn ($a) => $a->getAddress(), $courriel->getTo()));
        $this->assertSame('Demande reçue — Garage Boss PAM', $courriel->getSubject());
    }

    public function test_chaque_champ_de_mot_de_passe_a_son_oeil(): void
    {
        foreach (['/connexion', '/garage/connexion'] as $page) {
            $this->get($page)->assertOk()
                ->assertSee('aria-label="Afficher en clair : Mot de passe"', false)
                ->assertSee('x-bind:type="visible ? \'text\' : \'password\'"', false)
                ->assertSee('aria-controls="champ-password"', false)
                ->assertSee('type="password"', false); // masqué par défaut, même sans JavaScript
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
        $demande->forceFill(['first_name' => 'Léa', 'last_name' => 'Fictive', 'email' => 'visiteur@exemple.test', 'phone' => '514-555-0100',
            'city' => 'Montréal', 'consent_at' => now(), 'privacy_policy_version' => 'v1', 'status' => 'nouvelle', 'last_exchange_at' => now()])->save();

        return $demande;
    }
}
