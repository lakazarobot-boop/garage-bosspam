<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Enums\StatutClient;
use App\Enums\ZoneDeplacement;
use App\Models\BlockedPeriod;
use App\Models\Client;
use App\Models\Service;
use App\Models\User;
use App\Notifications\Client\AccesClient;
use App\Notifications\Client\CourrielRemplace;
use App\Notifications\Gabarit;
use App\Support\Deplacement;
use App\Support\Estimation;
use App\Support\HeuresOuverture;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Non-régression de la relecture de Pat sur l'étape 2 (2026-11-16), et décision du créateur sur le
 * changement de courriel d'un compte activé (propriétaire seulement, ancienne adresse toujours avertie).
 */
class RevueSecuriteEtape2Test extends TestCase
{
    use RefreshDatabase;

    private User $proprietaire;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutDefer();
        $this->proprietaire = User::factory()->proprietaire()->create();
    }

    private function coordonnees(array $autres = []): array
    {
        return $autres + [
            'nom' => 'Garage Boss PAM', 'nom_legal' => 'Boss PAM inc.', 'telephone' => '438-935-6470',
            'courriel' => 'bospam2017@outlook.com', 'zone' => 'Grand Montréal', 'responsable_nom' => '', 'responsable_courriel' => '',
        ];
    }

    /** Défaut 1 : un lien Markdown dans le nom du garage ou dans un prénom ne devient jamais un lien de courriel. */
    public function test_aucun_lien_ne_s_injecte_dans_les_courriels(): void
    {
        $employe = User::factory()->avecDroits([Permission::Parametres])->create();
        $this->actingAs($employe, 'garage');

        foreach (['Garage [Payez ici](https://pirate.example/x)', 'Garage pirate.example', 'Garage *gras*'] as $nom) {
            $this->put(route('garage.parametres.garage.update'), $this->coordonnees(['nom' => $nom]))->assertSessionHasErrors('nom');
        }
        $this->put(route('garage.parametres.garage.update'), $this->coordonnees(['nom' => 'Garage Boss PAM inc.', 'nom_legal' => 'Boss PAM & fils, inc.']))
            ->assertSessionHasNoErrors();

        // Et même une valeur déjà en base (ou un prénom saisi par le garage) est neutralisée dans le courriel.
        $client = Client::factory()->create(['first_name' => '[Cliquez](https://pirate.example)']);
        $html = (string) (new AccesClient('BP-ABCD-EFGH'))->toMail($client)->render();
        $this->assertStringNotContainsString('href="https://pirate.example', $html);
        $this->assertSame('\[Cliquez\]\(https://pirate.example\)', Gabarit::texte('[Cliquez](https://pirate.example)'));
    }

    /** Défaut 2 : un quartier homonyme d'une municipalité hors de l'île n'est jamais « gratuit ». */
    public function test_les_villes_homonymes_restent_a_confirmer(): void
    {
        foreach (['Mercier', 'Saint-Michel', 'Saint-Henri', 'Ville-Marie'] as $ville) {
            $this->assertSame(ZoneDeplacement::AConfirmer, Deplacement::zone(null, $ville), $ville);
        }
        $this->assertSame(ZoneDeplacement::Ile, Deplacement::zone(null, 'Mercier–Hochelaga-Maisonneuve'));
        $this->assertSame(ZoneDeplacement::Ile, Deplacement::zone('H1N 2B3', 'Mercier'));
    }

    /** Défaut 3 : une suspension échue ne bloque plus l'enregistrement de la fiche. */
    public function test_une_suspension_echue_ne_bloque_pas_la_fiche(): void
    {
        $this->travelTo(Carbon::parse('2027-04-10 10:00'));
        $pneus = Service::factory()->create(['suspended_until' => '2027-03-31', 'suspension_message' => 'Au printemps.']);
        $this->actingAs($this->proprietaire, 'garage');

        $this->get(route('garage.services.edit', $pneus))->assertDontSee('value="2027-03-31"', false)->assertDontSee('Au printemps.');

        // Même une ancienne page qui renvoie la date échue s'enregistre : la suspension est levée.
        $this->put(route('garage.services.update', $pneus), [
            'name' => $pneus->name, 'duration_minutes' => '60', 'buffer_minutes' => '30', 'price_type' => 'fixe', 'prix' => '120',
            'show_price' => '1', 'approval_mode' => 'auto', 'suspended_until' => '2027-03-31', 'suspension_message' => 'Au printemps.',
        ])->assertSessionHasNoErrors();

        $this->assertSame(12_000, $pneus->fresh()->price_cents);
        $this->assertNull($pneus->fresh()->suspended_until);
    }

    /** Défaut 4 : les champs masqués ne bloquent plus rien en silence, et toute erreur est résumée en haut de page. */
    public function test_les_champs_masques_ne_bloquent_rien(): void
    {
        $this->travelTo(Carbon::parse('2026-11-16 09:00'));
        $this->actingAs($this->proprietaire, 'garage');

        $this->post(route('garage.fermetures.store'), [
            'type' => 'jours', 'date_debut' => '2026-11-20', 'date_fin' => '2026-11-20', 'reason' => 'Journée pleine',
            'date' => '2026-11-20', 'heure_debut' => '15:00', 'heure_fin' => '14:00', // plage masquée, incohérente
        ])->assertSessionHasNoErrors();
        $this->assertSame(1, BlockedPeriod::count());

        $this->put(route('garage.parametres.frais.update'), [
            'frais_hors_ile' => '75', 'taxes_actives' => '0', 'tps_taux' => '5', 'tvq_taux' => '9,9755', 'tps_numero' => 'n\'importe quoi', 'tvq_numero' => '',
        ])->assertSessionHasNoErrors();
        $this->assertSame(7500, reglage('deplacement.frais_hors_ile_cents'));
        $this->assertSame(9975, reglage('taxes.tvq_taux')); // taux masqué : ni validé ni changé

        $this->from(route('garage.parametres.regles'))->followingRedirects()
            ->put(route('garage.parametres.regles.update'), ['delai_modification_heures' => '999', 'preavis_minimal_heures' => '1', 'horizon_jours' => '60', 'pas_minutes' => '30', 'plafond_a_venir' => '3'])
            ->assertSee('Rien n\'a été enregistré', false);
    }

    /** Défaut 5 : le nom et la zone réglés s'affichent sur les pages publiques. */
    public function test_le_nom_et_la_zone_regles_s_affichent_partout(): void
    {
        $this->actingAs($this->proprietaire, 'garage')
            ->put(route('garage.parametres.garage.update'), $this->coordonnees(['nom' => 'Mécanique Boss', 'zone' => 'Rive-Nord']))
            ->assertSessionHasNoErrors();

        $accueil = $this->get('/')->assertSee('Pourquoi choisir', false)->getContent();
        $this->assertStringNotContainsString('Garage Boss PAM', $accueil);
        $this->assertStringContainsString('Rive-Nord', $accueil);
        $this->assertStringNotContainsString('Garage Boss PAM', $this->get(route('client.connexion'))->getContent());
    }

    /** Défaut 6 : les plages de toute une période se lisent en une seule requête. */
    public function test_les_plages_d_une_periode_en_une_requete(): void
    {
        DB::enableQueryLog();
        $plages = HeuresOuverture::plagesEntre(Carbon::parse('2026-11-16'), Carbon::parse('2027-01-14'));
        $requetes = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertCount(60, $plages);
        $this->assertSame(1, $requetes);
        $this->assertSame([], $plages['2026-11-16']); // un lundi
        $this->assertSame('2026-11-17 08:00', $plages['2026-11-17'][0][0]->format('Y-m-d H:i'));
    }

    /** Défaut 7 : une zone « à confirmer » donne une estimation sans total, sans erreur. */
    public function test_l_estimation_accepte_des_frais_a_confirmer(): void
    {
        $estimation = new Estimation(10_000, Deplacement::frais(ZoneDeplacement::AConfirmer), ['tps' => 5000, 'tvq' => 9975]);

        $this->assertFalse($estimation->estComplete());
        $this->assertNull($estimation->total());
        $this->assertNull($estimation->tps());
        $this->assertTrue((new Estimation(null, 0, null))->estComplete());
    }

    /** Latent : une période en heures sur plusieurs jours a un libellé juste. */
    public function test_le_libelle_d_une_periode_en_heures_sur_deux_jours(): void
    {
        $periode = new BlockedPeriod(['starts_at' => '2026-11-20 13:00', 'ends_at' => '2026-11-21 10:00']);

        $this->assertSame('Du vendredi 20 novembre 2026, 13 h, au samedi 21 novembre 2026, 10 h', $periode->libelle());
    }

    /** Point tranché : seul le propriétaire désigne le responsable de la protection des renseignements (art. 3.1). */
    public function test_seul_le_proprietaire_designe_le_responsable_loi_25(): void
    {
        $employe = User::factory()->avecDroits([Permission::Parametres])->create(['name' => 'Employé Paramètres']);

        $this->actingAs($employe, 'garage')
            ->put(route('garage.parametres.garage.update'), $this->coordonnees(['responsable_nom' => 'Employé Paramètres', 'responsable_courriel' => 'employe@exemple.test']))
            ->assertSessionHasNoErrors();
        $this->assertNull(reglage('confidentialite.responsable_nom'));
        $this->assertNull(reglage('confidentialite.responsable_courriel'));
        $this->get(route('garage.parametres.garage'))->assertDontSee('name="responsable_nom"', false)->assertSee('Seul le propriétaire désigne le responsable');

        $this->actingAs($this->proprietaire, 'garage')
            ->put(route('garage.parametres.garage.update'), $this->coordonnees(['responsable_nom' => 'Marie Gagnon']))
            ->assertSessionHasNoErrors();
        $this->assertSame('Marie Gagnon', reglage('confidentialite.responsable_nom'));
    }

    public function test_un_preavis_qui_mange_l_horizon_est_refuse(): void
    {
        $this->actingAs($this->proprietaire, 'garage')
            ->put(route('garage.parametres.regles.update'), ['delai_modification_heures' => '48', 'preavis_minimal_heures' => '168', 'horizon_jours' => '7', 'pas_minutes' => '30', 'plafond_a_venir' => '3'])
            ->assertSessionHasErrors('preavis_minimal_heures');
    }

    public function test_une_saisie_forgee_en_tableau_ne_fait_pas_planter_la_page(): void
    {
        $service = Service::factory()->create();
        $this->actingAs($this->proprietaire, 'garage')->from(route('garage.services.edit', $service))->followingRedirects()
            ->put(route('garage.services.update', $service), ['name' => ['x'], 'duration_minutes' => ['60'], 'price_type' => 'fixe'])
            ->assertOk();
    }

    /** Décision du créateur : courriel d'un compte activé — propriétaire seulement, ancienne adresse avertie. */
    public function test_le_courriel_d_un_compte_active_ne_change_que_par_le_proprietaire(): void
    {
        Notification::fake();
        $client = Client::factory()->create(['email' => 'julie@exemple.test', 'status' => StatutClient::Actif, 'activated_at' => now()]);
        $employe = User::factory()->avecDroits([Permission::Clients])->create();
        $donnees = fn (string $courriel) => [
            'first_name' => $client->first_name, 'last_name' => $client->last_name, 'email' => $courriel,
            'contact_preference' => 'courriel',
        ];

        $this->actingAs($employe, 'garage');
        $this->get(route('garage.clients.edit', $client))->assertSee('seul le propriétaire peut changer son courriel');
        $this->put(route('garage.clients.update', $client), $donnees('employe.pirate@exemple.test'))->assertSessionHasErrors('email');
        $this->assertSame('julie@exemple.test', $client->fresh()->email);
        Notification::assertNothingSent();

        $this->actingAs($this->proprietaire, 'garage')
            ->put(route('garage.clients.update', $client), $donnees('julie.nouvelle@exemple.test'))
            ->assertSessionHas('statut', fn ($message) => str_contains($message, 'ancienne adresse du client a été prévenue'));

        $this->assertSame('julie.nouvelle@exemple.test', $client->fresh()->email);
        Notification::assertSentOnDemand(CourrielRemplace::class, function ($notification, $canaux, AnonymousNotifiable $destinataire) use ($client) {
            $texte = implode(' ', $notification->toMail($destinataire)->introLines);

            return $destinataire->routes['mail'] === 'julie@exemple.test'
                && str_contains($texte, 'j•••@e•••.test') && ! str_contains($texte, 'julie.nouvelle')
                && $client->exists;
        });
    }

    public function test_un_employe_corrige_encore_le_courriel_d_un_client_jamais_active(): void
    {
        Notification::fake();
        $client = Client::factory()->create(['email' => 'faute@exemple.test', 'status' => StatutClient::Invite, 'activated_at' => null]);
        $this->actingAs(User::factory()->avecDroits([Permission::Clients])->create(), 'garage')
            ->put(route('garage.clients.update', $client), [
                'first_name' => $client->first_name, 'last_name' => $client->last_name, 'email' => 'bonne@exemple.test', 'contact_preference' => 'courriel',
            ])->assertSessionHasNoErrors();

        $this->assertSame('bonne@exemple.test', $client->fresh()->email);
        Notification::assertNothingSent(); // aucun compte à protéger : le titulaire n'a jamais activé
    }
}
