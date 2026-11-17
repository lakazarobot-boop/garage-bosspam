<?php

namespace Tests\Feature\Garage;

use App\Enums\Permission;
use App\Enums\StatutClient;
use App\Enums\StatutRendezVous;
use App\Enums\TypePrix;
use App\Models\Appointment;
use App\Models\BlockedPeriod;
use App\Models\Client;
use App\Models\Service;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\EnvoieLaVersionAffichee;
use Tests\TestCase;

/**
 * Étape 5 (cahier M8, critère 12) : calendrier du garage. Le glisser-déposer lui-même (souris et doigt) est vérifié
 * dans le navigateur par tests/a11y/parcours-etape5.mjs ; ici, le flux et le déplacement côté serveur.
 * Lundi 16 novembre 2026, 9 h ; heures provisoires mardi au samedi 8 h-18 h.
 */
class CalendrierTest extends TestCase
{
    use EnvoieLaVersionAffichee, RefreshDatabase;

    private const ADRESSE = ['address_line' => '4521, rue Fabre', 'city' => 'Montréal', 'postal_code' => 'H2J 3V6'];

    private User $proprietaire;

    private Client $client;

    private Vehicle $vehicule;

    private Service $huile;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-11-16 09:00'));
        $this->proprietaire = User::factory()->proprietaire()->create();
        $this->client = Client::factory()->actif()->create(self::ADRESSE);
        $this->vehicule = Vehicle::factory()->for($this->client)->create();
        $this->huile = Service::query()->where('slug', 'changement-d-huile')->sole();
        $this->huile->forceFill(['price_type' => TypePrix::Fixe, 'price_cents' => 9000, 'duration_minutes' => 60, 'buffer_minutes' => 30])->save();
    }

    public function test_sans_le_droit_calendrier_rien_n_est_atteignable(): void
    {
        $rdv = $this->rdv('2026-11-18 10:00');
        $this->actingAs(User::factory()->avecDroits([Permission::RendezVous, Permission::Clients])->create(), 'garage');

        $this->get(route('garage.calendrier'))->assertForbidden();
        $this->getJson(route('garage.calendrier.evenements', ['start' => '2026-11-15', 'end' => '2026-11-22']))->assertForbidden();
        $this->postJson(route('garage.calendrier.deplacer', $rdv), ['debut' => '2026-11-19 10:00', 'mode' => 'appliquer', 'version' => $rdv->empreinte()])->assertForbidden();
        $this->get(route('garage.tableau-de-bord'))->assertDontSee('Cette semaine');
        $this->assertSame('2026-11-18 10:00', $rdv->fresh()->starts_at->format('Y-m-d H:i'));
    }

    public function test_la_page_donne_les_heures_d_ouverture_et_le_jour_demande(): void
    {
        $page = $this->actingAs($this->proprietaire, 'garage')->get(route('garage.calendrier', ['jour' => '2026-11-20', 'vue' => 'jour']))->assertOk()
            ->assertSee('Périodes bloquées')->assertSee('Hors des heures d\'ouverture', false);
        $config = $page->viewData('config');

        $this->assertContains(['daysOfWeek' => [2], 'startTime' => '08:00', 'endTime' => '18:00'], $config['heuresOuverture']);
        $this->assertSame([2, 3, 4, 5, 6], collect($config['heuresOuverture'])->pluck('daysOfWeek.0')->sort()->values()->all()); // ni lundi ni dimanche
        $this->assertSame(['2026-11-20', 'timeGridDay', '08:00:00', '00:30:00'], [$config['jour'], $config['vue'], $config['debutDefilement'], $config['pas']]);

        // Une vue ou un jour inventés sont ignorés.
        $config = $this->get(route('garage.calendrier', ['jour' => 'demain', 'vue' => 'annee']))->assertOk()->viewData('config');
        $this->assertSame([null, null], [$config['jour'], $config['vue']]);
    }

    public function test_le_flux_montre_rendez_vous_propositions_et_periodes_bloquees(): void
    {
        $confirme = $this->rdv('2026-11-18 10:00', StatutRendezVous::Confirme, ['internal_notes' => 'Chien méchant.']);
        $termine = $this->rdv('2026-11-14 10:00', StatutRendezVous::Termine);
        $this->rdv('2026-11-19 10:00', StatutRendezVous::Annule);
        $this->rdv('2026-11-19 13:00', StatutRendezVous::Refuse);
        $this->rdv('2026-12-01 10:00'); // hors de la période demandée
        BlockedPeriod::query()->create(['starts_at' => '2026-11-20 00:00', 'ends_at' => '2026-11-21 00:00', 'reason' => 'Congé']);

        $this->actingAs($this->proprietaire, 'garage')
            ->put(route('garage.rendez-vous.update', $confirme), $this->formulaire(['date' => '2026-11-21', 'heure' => '09:00', 'mode' => 'proposer']));

        $flux = $this->getJson(route('garage.calendrier.evenements', ['start' => '2026-11-09T00:00:00-05:00', 'end' => '2026-11-23T00:00:00-05:00']))->assertOk();
        $evenements = collect($flux->json())->keyBy('id');

        $this->assertEqualsCanonicalizing([$confirme->ref, $termine->ref, 'proposition-'.$confirme->ref, BlockedPeriod::query()->sole()->ref], $evenements->keys()->all());
        $this->assertSame(['rdv', 'rdv-proposition'], $evenements[$confirme->ref]['classNames']);
        $this->assertTrue($evenements[$confirme->ref]['editable']);
        $this->assertFalse($evenements[$termine->ref]['editable']);
        $this->assertSame(route('garage.rendez-vous.show', $confirme), $evenements[$confirme->ref]['url']);
        $this->assertSame(['2026-11-21T09:00:00', false, ['rdv', 'rdv-proposee']], [$evenements['proposition-'.$confirme->ref]['start'], $evenements['proposition-'.$confirme->ref]['editable'], $evenements['proposition-'.$confirme->ref]['classNames']]);
        $this->assertSame('background', $evenements->firstWhere('extendedProps.type', 'periode')['display']);

        // Rien d'interne ni de personnel au-delà du nécessaire : ni notes internes, ni courriel, ni adresse.
        $this->assertStringNotContainsString('Chien', $flux->getContent());
        $this->assertStringNotContainsString($this->client->email, $flux->getContent());
        $this->assertStringNotContainsString('rue Fabre', $flux->getContent());
    }

    public function test_le_flux_refuse_une_periode_trop_longue_ou_illisible(): void
    {
        $this->actingAs($this->proprietaire, 'garage');

        $this->getJson(route('garage.calendrier.evenements', ['start' => '2026-01-01', 'end' => '2026-12-31']))->assertStatus(422);
        $this->getJson(route('garage.calendrier.evenements', ['start' => 'n\'importe quoi', 'end' => '2026-11-22']))->assertStatus(422);
        $this->getJson(route('garage.calendrier.evenements', ['start' => ['x'], 'end' => '2026-11-22']))->assertStatus(422);
    }

    public function test_un_employe_calendrier_seul_deplace_sans_ouvrir_les_fiches(): void
    {
        $rdv = $this->rdv('2026-11-18 10:00');
        $employe = User::factory()->avecDroits([Permission::Calendrier])->create();
        $this->actingAs($employe, 'garage');

        $evenement = collect($this->getJson(route('garage.calendrier.evenements', ['start' => '2026-11-15', 'end' => '2026-11-22']))->json())->firstWhere('id', $rdv->ref);
        $this->assertArrayNotHasKey('url', $evenement); // jamais `null` : FullCalendar en ferait un lien vers « null »
        $config = $this->get(route('garage.calendrier'))->viewData('config');
        $this->assertSame([null, route('garage.fermetures')], [$config['nouveauRendezVous'], $config['bloquer']]);

        $this->postJson(route('garage.calendrier.deplacer', $rdv), ['debut' => '2026-11-19 14:00', 'mode' => 'appliquer', 'version' => $evenement['extendedProps']['version']])
            ->assertOk()->assertJson(['statut' => 'ok']);
        $this->assertSame('2026-11-19 14:00', $rdv->fresh()->starts_at->format('Y-m-d H:i'));
        $this->assertSame($employe->id, $rdv->evenements()->first()->actor_id);
    }

    /** Critère 12 côté serveur : appliquer, proposer, alertes, conflit, version périmée, statut final. */
    public function test_deplacer_par_glisser_deposer(): void
    {
        $rdv = $this->rdv('2026-11-18 10:00', StatutRendezVous::EnAttente, ['internal_notes' => 'Garder.', 'travel_fee_cents' => 2500]);
        $this->rdv('2026-11-20 10:00');
        $this->actingAs($this->proprietaire, 'garage');
        $deplacer = fn (array $donnees) => $this->postJson(route('garage.calendrier.deplacer', $rdv), $donnees + ['mode' => 'appliquer', 'version' => $rdv->fresh()->empreinte()]);

        // Appliquer : déplacé, confirmé, rien d'autre ne change (durée, frais, notes).
        $deplacer(['debut' => '2026-11-19 14:00'])->assertOk()->assertJson(['statut' => 'ok', 'message' => 'Rendez-vous '.$rdv->ref.' déplacé au jeudi 19 novembre 2026, 14 h et confirmé.']);
        $rdv->refresh();
        $this->assertSame(['2026-11-19 14:00', '2026-11-19 15:00', StatutRendezVous::Confirme, 2500, 'Garder.'],
            [$rdv->starts_at->format('Y-m-d H:i'), $rdv->ends_at->format('Y-m-d H:i'), $rdv->status, $rdv->travel_fee_cents, $rdv->internal_notes]);

        // Hors des heures : alertes (422), rien d'écrit ; confirmé : écrit.
        $deplacer(['debut' => '2026-11-19 19:00'])->assertStatus(422)->assertJson(['statut' => 'alertes'])
            ->assertJsonPath('alertes.0', 'En dehors des heures d\'ouverture de ce jour-là (8 h à 18 h).');
        $this->assertSame('2026-11-19 14:00', $rdv->fresh()->starts_at->format('Y-m-d H:i'));
        $deplacer(['debut' => '2026-11-19 19:00', 'forcer' => true])->assertOk();

        // Par-dessus un autre rendez-vous : refusé, même confirmé.
        $deplacer(['debut' => '2026-11-20 10:30', 'forcer' => true])->assertStatus(409)->assertJson(['statut' => 'erreur']);

        // Proposer : la date proposée, le rendez-vous reste.
        $deplacer(['debut' => '2026-11-21 09:00', 'mode' => 'proposer', 'message' => 'Samedi ?'])->assertOk()->assertJsonPath('statut', 'ok');
        $this->assertSame([StatutRendezVous::Proposition, '2026-11-19 19:00'], [$rdv->fresh()->status, $rdv->fresh()->starts_at->format('Y-m-d H:i')]);

        // Une version périmée (le calendrier n'était plus à jour) : refusée.
        $vieille = $rdv->fresh()->empreinte();
        $this->actingAs($this->client, 'client')->post(route('client.rendez-vous.proposition.refuser', $rdv->ref));
        $this->actingAs($this->proprietaire, 'garage')
            ->postJson(route('garage.calendrier.deplacer', $rdv), ['debut' => '2026-11-21 14:00', 'mode' => 'appliquer', 'version' => $vieille])
            ->assertStatus(409)->assertJsonPath('message', 'Ce rendez-vous a changé pendant que vous le regardiez (le client l\'a peut-être modifié) : relisez-le, puis recommencez.');

        // Un rendez-vous terminé ne se déplace plus.
        $fini = $this->rdv('2026-11-14 10:00', StatutRendezVous::Termine);
        $this->postJson(route('garage.calendrier.deplacer', $fini), ['debut' => '2026-11-21 14:00', 'mode' => 'appliquer', 'version' => $fini->empreinte()])->assertStatus(409);
        $this->postJson(route('garage.calendrier.deplacer', $rdv), ['debut' => 'demain', 'mode' => 'autre'])->assertStatus(422)->assertJsonValidationErrors(['debut', 'mode', 'version']);
    }

    public function test_pas_de_proposition_a_un_client_sans_compte_actif(): void
    {
        $invite = Client::factory()->create(['status' => StatutClient::Invite]);
        $rdv = Appointment::factory()->for($invite)->a('2026-11-18 10:00')->create(self::ADRESSE + ['service_id' => $this->huile->id]);
        $this->actingAs($this->proprietaire, 'garage');

        $evenement = collect($this->getJson(route('garage.calendrier.evenements', ['start' => '2026-11-15', 'end' => '2026-11-22']))->json())->firstWhere('id', $rdv->ref);
        $this->assertFalse($evenement['extendedProps']['peutProposer']);
        $this->postJson(route('garage.calendrier.deplacer', $rdv), ['debut' => '2026-11-19 10:00', 'mode' => 'proposer', 'version' => $rdv->empreinte()])->assertStatus(409);
    }

    /** Clic sur un créneau vide : bloquer (formulaire prérempli) ou prendre un rendez-vous (date et heure suivent). */
    public function test_un_creneau_vide_preremplit_les_formulaires(): void
    {
        $this->actingAs($this->proprietaire, 'garage');

        $this->get(route('garage.fermetures', ['type' => 'plage', 'date' => '2026-11-18', 'debut' => '15:00', 'fin' => '15:30']))->assertOk()
            ->assertSee('value="2026-11-18"', false)->assertSee('value="15:00"', false)->assertSee('value="15:30"', false)
            ->assertSee('x-data="{ type: \'plage\' }"', false);
        $this->get(route('garage.fermetures', ['type' => 'autre', 'date' => '<script>', 'debut' => '25:00']))->assertOk()
            ->assertSee('x-data="{ type: \'jours\' }"', false)->assertSee('value="13:00"', false)->assertDontSee('<script>', false);

        $this->get(route('garage.rendez-vous.create', ['date' => '2026-11-18', 'heure' => '15:00', 'q' => $this->client->last_name]))->assertOk()
            ->assertSee(route('garage.rendez-vous.create', ['client' => $this->client->ref, 'date' => '2026-11-18', 'heure' => '15:00']));
        $formulaire = $this->get(route('garage.rendez-vous.create', ['client' => $this->client->ref, 'date' => '2026-11-18', 'heure' => '15:00']))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/id="champ-date"[^>]*value="2026-11-18"/', $formulaire);
        $this->assertMatchesRegularExpression('/id="champ-heure"[^>]*value="15:00"/', $formulaire);
    }

    public function test_cette_semaine_au_tableau_de_bord(): void
    {
        $this->rdv('2026-11-18 10:00');
        $this->rdv('2026-11-18 14:00', StatutRendezVous::EnAttente);
        $this->rdv('2026-11-19 10:00', StatutRendezVous::Annule);

        $this->actingAs($this->proprietaire, 'garage')->get(route('garage.tableau-de-bord'))->assertOk()
            ->assertSee('Cette semaine')
            ->assertSeeInOrder(['Lun. 16', 'fermé', 'Mar. 17', 'libre', 'Mer. 18', '2 rendez-vous', 'Jeu. 19', 'libre'])
            ->assertSee(route('garage.calendrier', ['jour' => '2026-11-18', 'vue' => 'jour']))
            ->assertDontSee('Arrive à l\'étape 5', false);
    }

    // ------------------------------------------------------------------ outils

    private function rdv(string $debut, StatutRendezVous $statut = StatutRendezVous::Confirme, array $autres = []): Appointment
    {
        return Appointment::factory()->for($this->client)->a($debut)->create($autres + self::ADRESSE + [
            'service_id' => $this->huile->id, 'vehicle_id' => $this->vehicule->id, 'status' => $statut, 'price_cents' => 9000,
        ]);
    }

    /** @param  array<string, string|int>  $autres */
    private function formulaire(array $autres = []): array
    {
        return $autres + [
            'client' => $this->client->ref, 'service' => 'changement-d-huile', 'vehicule' => $this->vehicule->ref,
            'address_line' => '4521, rue Fabre', 'city' => 'Montréal', 'postal_code' => 'h2j3v6',
            'date' => '2026-11-18', 'heure' => '10:00', 'duree' => 60,
        ];
    }
}
