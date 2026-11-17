<?php

namespace Tests\Feature\Garage;

use App\Enums\ActionJournal;
use App\Enums\Permission;
use App\Models\ActivityLog;
use App\Models\Service;
use App\Models\User;
use App\Support\Estimation;
use App\Support\Reglages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Cahier M10 : coordonnées, règles des rendez-vous, frais de déplacement et taxes — droit « Paramètres ». */
class ParametresTest extends TestCase
{
    use RefreshDatabase;

    private User $proprietaire;

    protected function setUp(): void
    {
        parent::setUp();
        $this->proprietaire = User::factory()->proprietaire()->create(['name' => 'Patrick Boss']);
    }

    private function fraisTaxes(array $autres = []): array
    {
        return $autres + [
            'frais_hors_ile' => '60,00',
            'taxes_actives' => '0',
            'tps_taux' => '5',
            'tvq_taux' => '9,975',
            'tps_numero' => '',
            'tvq_numero' => '',
        ];
    }

    private function coordonnees(array $autres = []): array
    {
        return $autres + [
            'nom' => 'Garage Boss PAM',
            'nom_legal' => 'Boss PAM inc.',
            'telephone' => '438-935-6470',
            'courriel' => 'bospam2017@outlook.com',
            'zone' => 'Grand Montréal',
            'responsable_nom' => '',
            'responsable_courriel' => '',
        ];
    }

    public function test_les_valeurs_par_defaut_du_cahier(): void
    {
        $this->assertSame(48, reglage('rdv.delai_modification_heures'));
        $this->assertSame(60, reglage('rdv.horizon_jours'));
        $this->assertSame(30, reglage('rdv.pas_minutes'));
        $this->assertSame(6000, reglage('deplacement.frais_hors_ile_cents'));
        $this->assertFalse(reglage('taxes.actives'));
        $this->assertSame(9975, reglage('taxes.tvq_taux'));
        $this->assertNull(Estimation::tauxEnVigueur());
    }

    /** Critère 13 (deuxième moitié) : un employé « Paramètres » active les taxes ; l'estimation suit. */
    public function test_un_employe_parametres_active_les_taxes_et_l_estimation_suit(): void
    {
        $employe = User::factory()->avecDroits([Permission::Parametres])->create();
        $service = Service::factory()->create(['price_cents' => 10_000]);

        $this->actingAs($employe, 'garage')
            ->put(route('garage.parametres.frais.update'), $this->fraisTaxes([
                'taxes_actives' => '1', 'frais_hors_ile' => '75', 'tps_numero' => '123 456 789 rt 0001', 'tvq_numero' => '1234567890TQ0001',
            ]))
            ->assertRedirect(route('garage.parametres.frais'));

        $this->assertTrue(reglage('taxes.actives'));
        $this->assertSame(7500, reglage('deplacement.frais_hors_ile_cents'));
        $this->assertSame('123456789 RT0001', reglage('taxes.tps_numero'));
        $this->assertSame('1234567890 TQ0001', reglage('taxes.tvq_numero'));
        $this->assertSame(['tps' => 5000, 'tvq' => 9975], Estimation::tauxEnVigueur());
        $this->assertSame("100,00\u{00A0}$ avant taxes", $service->prixPourClient());

        $estimation = new Estimation($service->montantAffiche(), reglage('deplacement.frais_hors_ile_cents'), Estimation::tauxEnVigueur());
        $this->assertSame(875, $estimation->tps());   // 175,00 $ × 5 %
        $this->assertSame(1746, $estimation->tvq());  // 175,00 $ × 9,975 % = 17,456 → 17,46 $
        $this->assertSame(20_121, $estimation->total());

        $this->get(route('garage.parametres.frais'))->assertOk()->assertSee('201,21', false);

        $journal = ActivityLog::query()->where('action', ActionJournal::ParametresModifies)->sole();
        $this->assertSame('Frais et taxes', $journal->details['section']);
        $this->assertSame('non → oui', $journal->details['valeurs']['perception des taxes']);
        $this->assertSame("60,00\u{00A0}$ → 75,00\u{00A0}$", $journal->details['valeurs']['frais hors de l\'île']);
    }

    public function test_les_erreurs_des_frais_et_des_taxes(): void
    {
        $this->actingAs($this->proprietaire, 'garage');

        $this->put(route('garage.parametres.frais.update'), $this->fraisTaxes(['frais_hors_ile' => 'soixante']))->assertSessionHasErrors('frais_hors_ile');
        $this->put(route('garage.parametres.frais.update'), $this->fraisTaxes(['frais_hors_ile' => '900']))->assertSessionHasErrors('frais_hors_ile');
        $this->put(route('garage.parametres.frais.update'), $this->fraisTaxes(['taxes_actives' => '1', 'tps_taux' => '0']))->assertSessionHasErrors('tps_taux');
        $this->put(route('garage.parametres.frais.update'), $this->fraisTaxes(['taxes_actives' => '1', 'tvq_taux' => '45']))->assertSessionHasErrors('tvq_taux');
        $this->put(route('garage.parametres.frais.update'), $this->fraisTaxes(['taxes_actives' => '1', 'tps_numero' => '12345 RT0001']))->assertSessionHasErrors('tps_numero');

        $this->assertSame(6000, reglage('deplacement.frais_hors_ile_cents'));
        $this->assertSame(0, ActivityLog::count());
    }

    public function test_sans_changement_rien_n_est_ecrit_ni_consigne(): void
    {
        $this->actingAs($this->proprietaire, 'garage')
            ->put(route('garage.parametres.frais.update'), $this->fraisTaxes())
            ->assertSessionHas('statut', 'Aucun changement à enregistrer.');

        $this->assertDatabaseCount('settings', 0);
        $this->assertSame(0, ActivityLog::count());
    }

    public function test_les_coordonnees_changent_sur_le_site_et_le_journal_ne_garde_pas_les_valeurs(): void
    {
        $this->actingAs($this->proprietaire, 'garage')
            ->put(route('garage.parametres.garage.update'), $this->coordonnees([
                'telephone' => '(514) 555 0123', 'responsable_nom' => 'Marie Gagnon',
            ]))
            ->assertRedirect(route('garage.parametres.garage'));

        $this->assertSame('514-555-0123', reglage('garage.telephone'));
        $this->assertSame('+15145550123', reglage('garage.telephone_lien'));
        $this->get('/')->assertSee('514-555-0123')->assertSee('tel:+15145550123', false)->assertDontSee('438-935-6470');

        $journal = ActivityLog::query()->where('action', ActionJournal::ParametresModifies)->sole();
        $this->assertSame(['téléphone', 'responsable de la protection des renseignements'], $journal->details['champs']);
        $this->assertArrayNotHasKey('valeurs', $journal->details);
        $this->assertStringNotContainsString('Marie', json_encode($journal->details));
    }

    public function test_les_regles_des_rendez_vous(): void
    {
        $this->actingAs($this->proprietaire, 'garage');

        $this->put(route('garage.parametres.regles.update'), [
            'delai_modification_heures' => '24', 'preavis_minimal_heures' => '12', 'horizon_jours' => '90', 'pas_minutes' => '15', 'plafond_a_venir' => '5',
        ])->assertSessionHasNoErrors();

        $this->assertSame(24, reglage('rdv.delai_modification_heures'));
        $this->assertSame(12, reglage('rdv.preavis_minimal_heures'));
        $this->assertSame(90, reglage('rdv.horizon_jours'));
        $this->assertSame(15, reglage('rdv.pas_minutes'));
        $this->assertSame(5, reglage('rdv.plafond_a_venir'));

        $this->put(route('garage.parametres.regles.update'), [
            'delai_modification_heures' => '200', 'preavis_minimal_heures' => '-1', 'horizon_jours' => '3', 'pas_minutes' => '20', 'plafond_a_venir' => '0',
        ])->assertSessionHasErrors(['delai_modification_heures', 'preavis_minimal_heures', 'horizon_jours', 'pas_minutes', 'plafond_a_venir']);
    }

    public function test_tester_une_adresse(): void
    {
        $this->actingAs($this->proprietaire, 'garage')->from(route('garage.parametres.frais'));

        $this->post(route('garage.parametres.frais.tester'), ['test_code_postal' => 'h7n1a1'])
            ->assertSessionHas('zone_test', fn ($test) => $test['saisie'] === 'H7N 1A1'
                && $test['phrase'] === "Hors de l'île : frais de déplacement de 60,00\u{00A0}$" && ! $test['gratuit']);

        $this->post(route('garage.parametres.frais.tester'), ['test_ville' => 'Verdun'])
            ->assertSessionHas('zone_test', fn ($test) => $test['gratuit']);

        $this->post(route('garage.parametres.frais.tester'), [])->assertSessionHasErrors('test_code_postal');
    }

    /** Critère 8 : sans le droit « Paramètres », ni le menu ni l'adresse directe. */
    public function test_un_employe_sans_le_droit_n_atteint_aucun_parametre(): void
    {
        $employe = User::factory()->avecDroits([Permission::Clients, Permission::Services])->create();
        $this->actingAs($employe, 'garage');

        $this->get(route('garage.tableau-de-bord'))->assertDontSee(route('garage.parametres'), false);

        foreach (['garage.parametres', 'garage.parametres.garage', 'garage.parametres.heures', 'garage.parametres.regles', 'garage.parametres.frais', 'garage.fermetures'] as $route) {
            $this->get(route($route))->assertForbidden();
        }

        $this->put(route('garage.parametres.frais.update'), $this->fraisTaxes(['taxes_actives' => '1']))->assertForbidden();
        $this->put(route('garage.parametres.garage.update'), $this->coordonnees(['telephone' => '514-555-0000']))->assertForbidden();
        $this->put(route('garage.parametres.regles.update'), ['delai_modification_heures' => '1', 'preavis_minimal_heures' => '0', 'horizon_jours' => '7', 'pas_minutes' => '15', 'plafond_a_venir' => '9'])->assertForbidden();
        $this->post(route('garage.parametres.frais.tester'), ['test_code_postal' => 'H2X 1Y4'])->assertForbidden();

        $this->assertDatabaseCount('settings', 0);
    }

    public function test_la_vue_d_ensemble_resume_les_reglages(): void
    {
        $this->actingAs($this->proprietaire, 'garage')->get(route('garage.parametres'))
            ->assertOk()
            ->assertSee('Heures provisoires')
            ->assertSee('Mardi au samedi')
            ->assertSee('Patrick Boss (propriétaire, par défaut)')
            ->assertSee('non perçues');
    }

    public function test_un_reglage_inconnu_est_refuse(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        app(Reglages::class)->enregistrer(['garage.secret' => 'x']);
    }
}
