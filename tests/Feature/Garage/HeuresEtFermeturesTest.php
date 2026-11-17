<?php

namespace Tests\Feature\Garage;

use App\Enums\ActionJournal;
use App\Enums\Permission;
use App\Models\ActivityLog;
use App\Models\BlockedPeriod;
use App\Models\User;
use App\Support\HeuresOuverture;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Cahier M10 : heures d'ouverture (pauses, jours fermés) et périodes bloquées. */
class HeuresEtFermeturesTest extends TestCase
{
    use RefreshDatabase;

    private User $proprietaire;

    protected function setUp(): void
    {
        parent::setUp();
        $this->proprietaire = User::factory()->proprietaire()->create();
        $this->travelTo(Carbon::parse('2026-11-16 09:00'));
    }

    /** Semaine : mardi au vendredi 8 h-12 h et 13 h-18 h, samedi 9 h-15 h, dimanche et lundi fermés. */
    private function semaine(array $remplacements = []): array
    {
        $jours = [];
        foreach (range(1, 7) as $jour) {
            $jours[$jour] = match (true) {
                $jour === 1, $jour === 7 => ['ouvert' => '0', 'plages' => [['debut' => '08:00', 'fin' => '18:00'], ['debut' => '', 'fin' => '']]],
                $jour === 6 => ['ouvert' => '1', 'plages' => [['debut' => '09:00', 'fin' => '15:00'], ['debut' => '', 'fin' => '']]],
                default => ['ouvert' => '1', 'plages' => [['debut' => '08:00', 'fin' => '12:00'], ['debut' => '13:00', 'fin' => '18:00']]],
            };
        }

        return ['jours' => array_replace($jours, $remplacements)];
    }

    public function test_les_heures_de_depart_sont_provisoires_lundi_ferme(): void
    {
        $parJour = HeuresOuverture::parJour();

        $this->assertSame([], $parJour[1]);
        $this->assertSame([['08:00', '18:00']], $parJour[2]);
        $this->assertSame([], $parJour[7]);
        $this->assertNull(reglage('heures.confirmees_le'));

        $this->actingAs($this->proprietaire, 'garage')->get(route('garage.tableau-de-bord'))
            ->assertSee('Avant d\'ouvrir les réservations', false)
            ->assertSee('heures d\'ouverture sont provisoires');
    }

    /** Critère 13 : un employé « Paramètres » change les heures. */
    public function test_un_employe_parametres_enregistre_des_heures_avec_une_pause(): void
    {
        $employe = User::factory()->avecDroits([Permission::Parametres])->create();

        $this->actingAs($employe, 'garage')
            ->put(route('garage.parametres.heures.update'), $this->semaine())
            ->assertRedirect(route('garage.parametres.heures'))
            ->assertSessionHasNoErrors();

        $parJour = HeuresOuverture::parJour();
        $this->assertSame([['08:00', '12:00'], ['13:00', '18:00']], $parJour[3]);
        $this->assertSame([['09:00', '15:00']], $parJour[6]);
        $this->assertSame([], $parJour[1]);
        $this->assertSame('2026-11-16', reglage('heures.confirmees_le'));

        [$matin, $apresMidi] = HeuresOuverture::plagesLe(Carbon::parse('2026-11-18')); // un mercredi
        $this->assertSame('2026-11-18 08:00', $matin[0]->format('Y-m-d H:i'));
        $this->assertSame('2026-11-18 13:00', $apresMidi[0]->format('Y-m-d H:i'));
        $this->assertSame([], HeuresOuverture::plagesLe(Carbon::parse('2026-11-23'))); // un lundi

        $journal = ActivityLog::query()->where('action', ActionJournal::HeuresModifiees)->sole();
        $this->assertSame('8 h à 18 h → 8 h à 12 h et 13 h à 18 h', $journal->details['valeurs']['Mardi']);
        $this->assertTrue($journal->details['confirmation']);

        $this->get(route('garage.tableau-de-bord'))->assertDontSee('heures d\'ouverture sont provisoires');
    }

    public function test_confirmer_sans_rien_changer_vaut_confirmation(): void
    {
        $semaineActuelle = ['jours' => []];
        foreach (range(1, 7) as $jour) {
            $semaineActuelle['jours'][$jour] = in_array($jour, [1, 7], true)
                ? ['ouvert' => '0', 'plages' => [['debut' => '', 'fin' => '']]]
                : ['ouvert' => '1', 'plages' => [['debut' => '08:00', 'fin' => '18:00'], ['debut' => '', 'fin' => '']]];
        }

        $this->actingAs($this->proprietaire, 'garage')->put(route('garage.parametres.heures.update'), $semaineActuelle)
            ->assertSessionHas('statut', 'Heures confirmées : elles serviront au calcul des créneaux.');
        $this->assertSame('2026-11-16', reglage('heures.confirmees_le'));

        $this->put(route('garage.parametres.heures.update'), $semaineActuelle)->assertSessionHas('statut', 'Aucun changement à enregistrer.');
        $this->assertSame(1, ActivityLog::count());
    }

    public function test_les_heures_impossibles_sont_refusees_sans_rien_effacer(): void
    {
        $this->actingAs($this->proprietaire, 'garage');
        $avant = HeuresOuverture::parJour();

        $cas = [
            2 => ['ouvert' => '1', 'plages' => [['debut' => '18:00', 'fin' => '08:00']]],                                   // fin avant début
            3 => ['ouvert' => '1', 'plages' => [['debut' => '08:10', 'fin' => '17:00']]],                                   // pas au quart d'heure
            4 => ['ouvert' => '1', 'plages' => [['debut' => '08:00', 'fin' => '12:00'], ['debut' => '11:00', 'fin' => '17:00']]], // chevauchement
            5 => ['ouvert' => '1', 'plages' => [['debut' => '', 'fin' => '']]],                                            // ouvert sans plage
        ];

        foreach ($cas as $jour => $donnees) {
            $this->put(route('garage.parametres.heures.update'), $this->semaine([$jour => $donnees]))
                ->assertSessionHasErrors('jours.'.$jour);
        }

        $tousFermes = ['jours' => array_fill(1, 7, ['ouvert' => '0'])];
        $this->put(route('garage.parametres.heures.update'), $tousFermes)->assertSessionHasErrors('jours');

        $this->assertSame($avant, HeuresOuverture::parJour());
        $this->assertNull(reglage('heures.confirmees_le'));
    }

    public function test_un_employe_sans_parametres_ne_change_pas_les_heures(): void
    {
        $this->actingAs(User::factory()->avecDroits([Permission::Calendrier])->create(), 'garage')
            ->put(route('garage.parametres.heures.update'), $this->semaine())->assertForbidden();
    }

    public function test_bloquer_des_journees_entieres(): void
    {
        $this->actingAs($this->proprietaire, 'garage')
            ->post(route('garage.fermetures.store'), [
                'type' => 'jours', 'date_debut' => '2026-12-22', 'date_fin' => '2027-01-03', 'reason' => 'Vacances des Fêtes',
            ])
            ->assertRedirect(route('garage.fermetures'));

        $periode = BlockedPeriod::sole();
        $this->assertSame('2026-12-22 00:00:00', $periode->starts_at->format('Y-m-d H:i:s'));
        $this->assertSame('2027-01-04 00:00:00', $periode->ends_at->format('Y-m-d H:i:s')); // fin exclue
        $this->assertSame('Du mardi 22 décembre 2026 au dimanche 3 janvier 2027 inclus', $periode->libelle());
        $this->assertMatchesRegularExpression('/^FER-[0-9A-Z]{6}$/', $periode->ref);

        $journal = ActivityLog::query()->where('action', ActionJournal::FermetureAjoutee)->sole();
        $this->assertSame($periode->libelle(), $journal->details['periode']);
        $this->assertStringNotContainsString('Vacances', json_encode($journal->details)); // le motif n'est jamais consigné

        $this->get(route('garage.fermetures'))->assertSee('Vacances des Fêtes')->assertSee(route('garage.fermetures.destroy', $periode), false);
    }

    public function test_un_employe_calendrier_bloque_une_plage_d_heures(): void
    {
        $employe = User::factory()->avecDroits([Permission::Calendrier])->create();

        $this->actingAs($employe, 'garage')
            ->post(route('garage.fermetures.store'), [
                'type' => 'plage', 'date' => '2026-11-20', 'heure_debut' => '13:00', 'heure_fin' => '17:00', 'reason' => 'Rendez-vous pris au téléphone',
            ])->assertSessionHasNoErrors();

        $periode = BlockedPeriod::sole();
        $this->assertSame('Vendredi 20 novembre 2026, de 13 h à 17 h', $periode->libelle());
        $this->assertSame($employe->id, $periode->created_by_user_id);

        // Il atteint les fermetures, pas le reste des paramètres ; le sous-menu ne lui montre rien d'autre.
        $this->get(route('garage.fermetures'))->assertOk()->assertDontSee(route('garage.parametres.heures'), false);
        $this->get(route('garage.parametres'))->assertForbidden();
        $this->get(route('garage.calendrier'))->assertSee(route('garage.fermetures'), false);
    }

    public function test_les_periodes_impossibles_sont_refusees(): void
    {
        $this->actingAs($this->proprietaire, 'garage');

        $this->post(route('garage.fermetures.store'), ['type' => 'jours', 'date_debut' => '2026-11-15', 'date_fin' => '2026-11-15', 'reason' => 'x'])
            ->assertSessionHasErrors('date_debut');
        $this->post(route('garage.fermetures.store'), ['type' => 'jours', 'date_debut' => '2026-11-20', 'date_fin' => '2026-11-19', 'reason' => 'x'])
            ->assertSessionHasErrors('date_fin');
        $this->post(route('garage.fermetures.store'), ['type' => 'plage', 'date' => '2026-11-20', 'heure_debut' => '15:00', 'heure_fin' => '14:00', 'reason' => 'x'])
            ->assertSessionHasErrors('heure_fin');
        $this->post(route('garage.fermetures.store'), ['type' => 'plage', 'date' => '2026-11-16', 'heure_debut' => '07:00', 'heure_fin' => '08:30', 'reason' => 'x'])
            ->assertSessionHasErrors('heure_fin'); // déjà passée à 9 h
        $this->post(route('garage.fermetures.store'), ['type' => 'jours', 'date_debut' => '2026-11-20', 'date_fin' => '2026-11-20', 'reason' => ''])
            ->assertSessionHasErrors('reason');

        $this->assertSame(0, BlockedPeriod::count());
    }

    public function test_debloquer_une_periode(): void
    {
        $periode = BlockedPeriod::create(['starts_at' => '2026-11-25 00:00', 'ends_at' => '2026-11-26 00:00', 'reason' => 'Journée pleine']);

        $this->actingAs($this->proprietaire, 'garage')
            ->delete(route('garage.fermetures.destroy', $periode))
            ->assertRedirect(route('garage.fermetures'));

        $this->assertSame(0, BlockedPeriod::count());
        $journal = ActivityLog::query()->where('action', ActionJournal::FermetureSupprimee)->sole();
        $this->assertSame('Mercredi 25 novembre 2026, toute la journée', $journal->details['periode']);
        $this->assertSame($periode->ref, $journal->refSujet());
        $this->get(route('garage.journal'))->assertSee('a supprimé une période bloquée')->assertSee('Mercredi 25 novembre 2026, toute la journée');
    }

    public function test_un_employe_clients_ne_bloque_rien(): void
    {
        $periode = BlockedPeriod::create(['starts_at' => '2026-11-25 00:00', 'ends_at' => '2026-11-26 00:00', 'reason' => 'Journée pleine']);
        $this->actingAs(User::factory()->avecDroits([Permission::Clients])->create(), 'garage');

        $this->get(route('garage.fermetures'))->assertForbidden();
        $this->post(route('garage.fermetures.store'), ['type' => 'jours', 'date_debut' => '2026-11-20', 'date_fin' => '2026-11-20', 'reason' => 'x'])->assertForbidden();
        $this->delete(route('garage.fermetures.destroy', $periode))->assertForbidden();
        $this->assertSame(1, BlockedPeriod::count());
    }

    public function test_seules_les_periodes_en_cours_et_a_venir_sont_listees(): void
    {
        BlockedPeriod::create(['starts_at' => '2026-11-10 00:00', 'ends_at' => '2026-11-11 00:00', 'reason' => 'Passée']);
        BlockedPeriod::create(['starts_at' => '2026-11-16 00:00', 'ends_at' => '2026-11-17 00:00', 'reason' => 'Aujourd\'hui']);

        $this->actingAs($this->proprietaire, 'garage')->get(route('garage.fermetures'))
            ->assertSee('Aujourd\'hui')->assertDontSee('Passée');
    }
}
