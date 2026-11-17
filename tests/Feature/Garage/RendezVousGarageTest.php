<?php

namespace Tests\Feature\Garage;

use App\Enums\Permission;
use App\Enums\StatutRendezVous;
use App\Enums\TypePrix;
use App\Models\Appointment;
use App\Models\AppointmentEvent;
use App\Models\AppointmentProposal;
use App\Models\BlockedPeriod;
use App\Models\Client;
use App\Models\Service;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\CalculCreneaux;
use App\Support\TransitionRendezVous;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\EnvoieLaVersionAffichee;
use Tests\TestCase;

/**
 * Étape 4 (cahier M7) : le garage traite les rendez-vous. Critère 5 (accepter, refuser avec motif, appliquer ou
 * proposer ; le client accepte ou refuse une proposition), règles « souples, avec alerte » pour le garage
 * (décision du créateur, 2026-11-17), terminer avec kilométrage et vidange, absent.
 * Lundi 16 novembre 2026, 9 h ; heures provisoires mardi au samedi 8 h-18 h, préavis 24 h, horizon 60 jours.
 */
class RendezVousGarageTest extends TestCase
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
        $this->vehicule = Vehicle::factory()->for($this->client)->create(['mileage' => 120000]);
        $this->huile = Service::query()->where('slug', 'changement-d-huile')->sole();
        $this->huile->forceFill(['price_type' => TypePrix::Fixe, 'price_cents' => 9000, 'show_price' => true, 'duration_minutes' => 60, 'buffer_minutes' => 30])->save();
    }

    // ------------------------------------------------------------------ droits et boîte « À traiter »

    public function test_sans_le_droit_rien_n_est_atteignable(): void
    {
        $rdv = $this->rdv('2026-11-18 10:00', StatutRendezVous::EnAttente);
        $employe = User::factory()->avecDroits([Permission::Clients, Permission::Calendrier])->create();
        $this->actingAs($employe, 'garage');

        foreach ([route('garage.a-traiter'), route('garage.rendez-vous'), route('garage.rendez-vous.create'), route('garage.rendez-vous.show', $rdv), route('garage.rendez-vous.edit', $rdv),
            route('garage.rendez-vous.heures-libres', ['jour' => '2026-11-18', 'duree' => 60, 'service' => 'changement-d-huile'])] as $adresse) {
            $this->get($adresse)->assertForbidden();
        }

        foreach (['accepter', 'refuser', 'annuler', 'terminer', 'absent'] as $action) {
            $this->post(route('garage.rendez-vous.'.$action, $rdv), ['motif_refus' => 'x', 'motif_annulation' => 'x'])->assertForbidden();
        }

        $this->post(route('garage.rendez-vous.store'), $this->formulaire())->assertForbidden();
        $this->assertSame(StatutRendezVous::EnAttente, $rdv->fresh()->status);
        $this->assertSame(1, Appointment::count());
    }

    public function test_a_traiter_dit_pourquoi_chaque_rendez_vous_attend(): void
    {
        $nouveau = TransitionRendezVous::reserver($this->client, $this->manuel(), $this->vehicule, self::ADRESSE, Carbon::parse('2026-11-18 10:00'), null);
        $modifie = $this->rdv('2026-11-24 10:00');
        $this->actingAs($this->client, 'client');
        TransitionRendezVous::modifierParClient($modifie, $this->huile, $this->vehicule, self::ADRESSE, Carbon::parse('2026-11-24 14:00'), 'Plutôt l\'après-midi.');

        $this->actingAs($this->proprietaire, 'garage')->get(route('garage.a-traiter'))->assertOk()
            ->assertSeeInOrder([$nouveau->ref, 'Nouvelle réservation', $modifie->ref, 'Modifié par le client'])
            ->assertSee(route('garage.rendez-vous.accepter', $nouveau), false);

        $this->get(route('garage.tableau-de-bord'))->assertSee('2</strong> rendez-vous en attente', false);
    }

    // ------------------------------------------------------------------ accepter, refuser, annuler

    public function test_accepter_puis_ne_plus_pouvoir_refuser(): void
    {
        $rdv = $this->rdv('2026-11-18 10:00', StatutRendezVous::EnAttente);
        $this->actingAs($this->proprietaire, 'garage')->from(route('garage.a-traiter'));

        $this->post(route('garage.rendez-vous.accepter', $rdv))->assertRedirect(route('garage.a-traiter'))->assertSessionHas('statut');
        $this->assertSame(StatutRendezVous::Confirme, $rdv->fresh()->status);
        $evenement = AppointmentEvent::query()->where('appointment_id', $rdv->id)->sole();
        $this->assertSame(['garage', $this->proprietaire->id, 'accepte', 'en_attente', 'confirme'], [$evenement->actor_type, $evenement->actor_id, $evenement->action, $evenement->from_status, $evenement->to_status]);

        // Transition non prévue (§ 3) : un confirmé ne se « refuse » pas.
        $this->post(route('garage.rendez-vous.refuser', $rdv), ['motif_refus' => 'Trop tard.'])->assertSessionHas('erreur');
        $this->assertSame(StatutRendezVous::Confirme, $rdv->fresh()->status);
    }

    public function test_une_date_passee_ne_s_accepte_pas(): void
    {
        $rdv = $this->rdv('2026-11-14 10:00', StatutRendezVous::EnAttente);

        $this->actingAs($this->proprietaire, 'garage')->post(route('garage.rendez-vous.accepter', $rdv))
            ->assertSessionHas('erreur', 'La date de ce rendez-vous est passée : déplacez-le ou refusez-le.');
        $this->assertSame(StatutRendezVous::EnAttente, $rdv->fresh()->status);
    }

    public function test_refuser_avec_un_motif_que_le_client_voit(): void
    {
        $rdv = $this->rdv('2026-11-18 10:00', StatutRendezVous::EnAttente);
        $this->actingAs($this->proprietaire, 'garage');

        $this->post(route('garage.rendez-vous.refuser', $rdv), ['motif_refus' => ''])->assertSessionHasErrorsIn('refus', 'motif_refus');
        $this->post(route('garage.rendez-vous.refuser', $rdv), ['motif_refus' => 'Pièce introuvable avant décembre.'])->assertRedirect(route('garage.rendez-vous.show', $rdv));

        $rdv->refresh();
        $this->assertSame([StatutRendezVous::Refuse, 'Pièce introuvable avant décembre.'], [$rdv->status, $rdv->status_reason]);
        $this->assertStringNotContainsString('Pièce', json_encode(AppointmentEvent::query()->pluck('changes')));

        $this->actingAs($this->client, 'client')->get(route('client.rendez-vous.show', $rdv->ref))
            ->assertSee('Refusé')->assertSee('Pièce introuvable avant décembre.');
    }

    public function test_le_garage_annule_toujours_et_libere_le_creneau(): void
    {
        $rdv = $this->rdv('2026-11-17 10:00'); // demain : le client, lui, ne peut plus annuler (48 h)

        $this->actingAs($this->proprietaire, 'garage')
            ->post(route('garage.rendez-vous.annuler', $rdv), ['motif_annulation' => 'Camion en panne, je vous rappelle.'])
            ->assertRedirect(route('garage.rendez-vous.show', $rdv));

        $this->assertSame(StatutRendezVous::Annule, $rdv->fresh()->status);
        $this->assertSame(0, Appointment::query()->quiRetiennent()->count());
    }

    /** Table des transitions (§ 3) : un rendez-vous terminé, refusé, annulé ou absent ne bouge plus. */
    public function test_un_statut_final_ne_change_plus(): void
    {
        $this->actingAs($this->proprietaire, 'garage');

        foreach ([StatutRendezVous::Termine, StatutRendezVous::Refuse, StatutRendezVous::Annule, StatutRendezVous::Absent] as $i => $final) {
            $rdv = $this->rdv(sprintf('2026-11-%02d %02d:00', 14 - $i % 2, 8 + $i), $final);

            $this->post(route('garage.rendez-vous.annuler', $rdv), ['motif_annulation' => 'Essai.'])->assertSessionHas('erreur');
            $this->get(route('garage.rendez-vous.edit', $rdv))->assertRedirect(route('garage.rendez-vous.show', $rdv));
            $this->put(route('garage.rendez-vous.update', $rdv), $this->formulaire(['mode' => 'appliquer']))->assertSessionHasErrors('heure');
            $this->assertSame($final, $rdv->fresh()->status);
        }

        $this->assertSame(0, AppointmentEvent::count());
    }

    // ------------------------------------------------------------------ prise de rendez-vous par le garage

    public function test_le_garage_reserve_sans_preavis_ni_horizon_et_confirme_d_emblee(): void
    {
        $this->actingAs($this->proprietaire, 'garage');

        // Demain 9 h (sous le préavis de 24 h) et dans 100 jours (au-delà de 60) : aucune alerte.
        foreach (['2026-11-17' => '09:00', '2027-02-24' => '10:00'] as $date => $heure) {
            $this->post(route('garage.rendez-vous.store'), $this->formulaire(['date' => $date, 'heure' => $heure]))
                ->assertSessionHasNoErrors()->assertSessionMissing('alertes');
        }

        $rdv = Appointment::query()->orderBy('id')->first();
        $this->assertSame([StatutRendezVous::Confirme, 'garage', 9000, 0], [$rdv->status, $rdv->source, $rdv->price_cents, $rdv->travel_fee_cents]);
        $this->assertSame('2026-11-17 10:00', $rdv->ends_at->format('Y-m-d H:i'));
        $this->assertSame('cree', $rdv->evenements()->sole()->action);
        $this->assertSame($this->proprietaire->id, $rdv->evenements()->sole()->actor_id);
    }

    public function test_hors_des_regles_le_garage_doit_confirmer(): void
    {
        BlockedPeriod::query()->create(['starts_at' => '2026-11-20 00:00', 'ends_at' => '2026-11-21 00:00', 'reason' => 'Congé']);
        $this->actingAs($this->proprietaire, 'garage')->from(route('garage.rendez-vous.create', ['client' => $this->client->ref]));

        $cas = [
            ['2026-11-23', '10:00', 'Le garage est fermé le lundi.'],                   // lundi
            ['2026-11-18', '17:30', 'En dehors des heures d\'ouverture de ce jour-là'], // finit à 18 h 30
            ['2026-11-20', '10:00', 'Pendant une période bloquée'],
        ];

        foreach ($cas as [$date, $heure, $alerte]) {
            $this->post(route('garage.rendez-vous.store'), $this->formulaire(['date' => $date, 'heure' => $heure]))
                ->assertSessionHas('alertes', fn (array $alertes) => str_contains(implode(' ', $alertes), $alerte));
        }
        $this->assertSame(0, Appointment::count());

        $this->post(route('garage.rendez-vous.store'), $this->formulaire(['date' => '2026-11-23', 'heure' => '10:00', 'forcer' => '1']))->assertSessionHasNoErrors();
        $this->assertSame('2026-11-23 10:00', Appointment::query()->sole()->starts_at->format('Y-m-d H:i'));
    }

    public function test_jamais_par_dessus_un_autre_rendez_vous_meme_en_confirmant(): void
    {
        $autre = $this->rdv('2026-11-18 10:00'); // 10 h-11 h, puis 30 min de route
        $this->actingAs($this->proprietaire, 'garage')->from(route('garage.rendez-vous.create', ['client' => $this->client->ref]));

        $this->post(route('garage.rendez-vous.store'), $this->formulaire(['date' => '2026-11-18', 'heure' => '11:00', 'forcer' => '1', 'vehicule' => 'nouveau', 'nouveau_make' => 'Kia', 'nouveau_model' => 'Soul']))
            ->assertSessionHasErrors(['heure' => 'Ce moment est déjà pris par '.$autre->ref.' (mercredi 18 novembre 2026, 10 h) : choisissez une autre heure.']);
        $this->assertSame(1, Appointment::count());
        $this->assertSame(1, $this->client->vehicles()->count()); // le véhicule ajouté n'est pas resté sans rendez-vous

        $this->post(route('garage.rendez-vous.store'), $this->formulaire(['date' => '2026-11-18', 'heure' => '11:30', 'vehicule' => 'nouveau', 'nouveau_make' => 'Kia', 'nouveau_model' => 'Soul']))->assertSessionHasNoErrors();
        $this->assertSame('Kia Soul', Appointment::query()->latest('id')->first()->vehicle->nom());
    }

    public function test_le_plafond_des_clients_ne_s_applique_pas_au_garage(): void
    {
        foreach (['2026-11-18', '2026-11-19', '2026-11-20'] as $jour) {
            $this->rdv($jour.' 10:00');
        }

        $this->actingAs($this->proprietaire, 'garage')->post(route('garage.rendez-vous.store'), $this->formulaire(['date' => '2026-11-21']))->assertSessionHasNoErrors();
        $this->assertSame(4, $this->client->appointments()->aVenir()->count());
    }

    public function test_les_heures_libres_du_jour_pour_le_garage(): void
    {
        $this->rdv('2026-11-17 10:00');
        $this->actingAs($this->proprietaire, 'garage');

        $heures = collect($this->getJson(route('garage.rendez-vous.heures-libres', ['jour' => '2026-11-17', 'duree' => 60, 'service' => 'changement-d-huile']))
            ->assertOk()->json('heures'))->pluck('valeur');

        $this->assertTrue($heures->contains('08:30')); // demain matin : pas de préavis pour le garage
        $this->assertFalse($heures->contains('09:00')); // 9 h-10 h + 30 min de route déborde sur 10 h
        $this->assertFalse($heures->contains('10:30'));
        $this->assertTrue($heures->contains('11:30'));
        $this->assertSame('17:00', $heures->last());
    }

    // ------------------------------------------------------------------ modifier : appliquer ou proposer (D14)

    public function test_appliquer_un_deplacement_confirme_et_garde_le_prix(): void
    {
        $rdv = $this->rdv('2026-11-18 10:00', StatutRendezVous::EnAttente, ['price_cents' => 8000]);
        $this->actingAs($this->proprietaire, 'garage');

        $this->put(route('garage.rendez-vous.update', $rdv), $this->formulaire(['date' => '2026-11-19', 'heure' => '13:00', 'mode' => 'appliquer', 'frais' => '25']))
            ->assertRedirect(route('garage.rendez-vous.show', $rdv));

        $rdv->refresh();
        $this->assertSame(['2026-11-19 13:00', StatutRendezVous::Confirme, 8000, 2500], [$rdv->starts_at->format('Y-m-d H:i'), $rdv->status, $rdv->price_cents, $rdv->travel_fee_cents]);
        $evenement = $rdv->evenements()->first();
        $this->assertSame('modifie_par_garage', $evenement->action);
        $this->assertEqualsCanonicalizing(['starts_at', 'ends_at', 'travel_fee_cents'], $evenement->changes['champs']);

        // Rien de changé : rien d'écrit.
        $this->put(route('garage.rendez-vous.update', $rdv), $this->formulaire(['date' => '2026-11-19', 'heure' => '13:00', 'mode' => 'appliquer', 'frais' => '25']))
            ->assertSessionHas('statut', 'Aucun changement : le rendez-vous reste tel quel.');
        $this->assertSame(1, $rdv->evenements()->count());
    }

    public function test_proposer_puis_le_client_accepte(): void
    {
        $rdv = $this->rdv('2026-11-18 10:00');
        $this->actingAs($this->proprietaire, 'garage');

        $this->put(route('garage.rendez-vous.update', $rdv), $this->formulaire(['date' => '2026-11-19', 'heure' => '14:00', 'mode' => 'proposer', 'message' => 'Je peux passer jeudi.']))
            ->assertRedirect(route('garage.rendez-vous.show', $rdv));

        $rdv->refresh();
        $this->assertSame([StatutRendezVous::Proposition, '2026-11-18 10:00'], [$rdv->status, $rdv->starts_at->format('Y-m-d H:i')]);
        $proposition = AppointmentProposal::query()->sole();
        $this->assertSame(['2026-11-19 14:00', '2026-11-19 15:00', 'Je peux passer jeudi.'], [$proposition->starts_at->format('Y-m-d H:i'), $proposition->ends_at->format('Y-m-d H:i'), $proposition->message]);

        // Les deux créneaux restent retenus : aucun client ne peut prendre l'un ou l'autre.
        $this->assertFalse(CalculCreneaux::estLibre($this->huile, Carbon::parse('2026-11-18 10:00')));
        $this->assertFalse(CalculCreneaux::estLibre($this->huile, Carbon::parse('2026-11-19 14:00')));

        // Le client répond depuis son espace.
        $this->actingAs($this->client, 'client')->get(route('client.rendez-vous.show', $rdv->ref))
            ->assertSee('Le garage vous propose une autre date')->assertSee('Je peux passer jeudi.');
        $this->get(route('client.espace'))->assertSee('Le garage vous propose une autre date');

        $this->post(route('client.rendez-vous.proposition.accepter', $rdv->ref))->assertRedirect(route('client.rendez-vous.show', $rdv->ref));
        $rdv->refresh();
        $this->assertSame([StatutRendezVous::Confirme, '2026-11-19 14:00', '2026-11-19 15:00'], [$rdv->status, $rdv->starts_at->format('Y-m-d H:i'), $rdv->ends_at->format('Y-m-d H:i')]);
        $this->assertSame('acceptee', $proposition->fresh()->status);
        $this->assertTrue(CalculCreneaux::estLibre($this->huile, Carbon::parse('2026-11-18 10:00')));

        // Une seconde réponse (la page d'avant, avec la même proposition) ne fait rien.
        $this->post(route('client.rendez-vous.proposition.refuser', $rdv->ref), ['proposition' => $proposition->id])->assertSessionHas('erreur');
        $this->assertSame(StatutRendezVous::Confirme, $rdv->fresh()->status);
    }

    public function test_un_autre_client_ne_repond_pas_a_la_proposition(): void
    {
        $rdv = $this->rdv('2026-11-18 10:00');
        $this->actingAs($this->proprietaire, 'garage')
            ->put(route('garage.rendez-vous.update', $rdv), $this->formulaire(['date' => '2026-11-19', 'heure' => '14:00', 'mode' => 'proposer']));

        $intrus = Client::factory()->actif()->create();
        $this->actingAs($intrus, 'client')->post(route('client.rendez-vous.proposition.accepter', $rdv->ref))->assertNotFound();
        $this->post(route('client.rendez-vous.proposition.refuser', $rdv->ref))->assertNotFound();
        $this->get(route('client.rendez-vous.show', $rdv->ref))->assertNotFound();
        $this->assertSame(StatutRendezVous::Proposition, $rdv->fresh()->status);
    }

    public function test_le_client_refuse_la_proposition_et_garde_sa_date(): void
    {
        $rdv = $this->rdv('2026-11-18 10:00');
        $this->actingAs($this->proprietaire, 'garage')
            ->put(route('garage.rendez-vous.update', $rdv), $this->formulaire(['date' => '2026-11-19', 'heure' => '14:00', 'mode' => 'proposer']));

        $this->actingAs($this->client, 'client')->post(route('client.rendez-vous.proposition.refuser', $rdv->ref))->assertSessionHas('statut');

        $rdv->refresh();
        $this->assertSame([StatutRendezVous::EnAttente, '2026-11-18 10:00'], [$rdv->status, $rdv->starts_at->format('Y-m-d H:i')]);
        $this->assertTrue(CalculCreneaux::estLibre($this->huile, Carbon::parse('2026-11-19 14:00')));
        $this->actingAs($this->proprietaire, 'garage')->get(route('garage.a-traiter'))->assertSee('Autre date refusée');
    }

    public function test_une_proposition_sans_reponse_tombe_une_fois_sa_date_passee(): void
    {
        $rdv = $this->rdv('2026-11-24 10:00');
        $this->actingAs($this->proprietaire, 'garage')
            ->put(route('garage.rendez-vous.update', $rdv), $this->formulaire(['date' => '2026-11-18', 'heure' => '14:00', 'mode' => 'proposer']));

        $this->artisan('rendez-vous:expirer-propositions')->expectsOutput('Aucune proposition à faire tomber.')->assertSuccessful();

        $this->travelTo(Carbon::parse('2026-11-18 14:05'));
        $this->artisan('rendez-vous:expirer-propositions')->expectsOutput('1 proposition(s) tombée(s).')->assertSuccessful();

        $rdv->refresh();
        $this->assertSame([StatutRendezVous::EnAttente, '2026-11-24 10:00'], [$rdv->status, $rdv->starts_at->format('Y-m-d H:i')]);
        $this->assertSame(['systeme', null], [$rdv->evenements()->first()->actor_type, $rdv->evenements()->first()->actor_id]);
        $this->get(route('garage.a-traiter'))->assertSee('Autre date restée sans réponse');
    }

    public function test_appliquer_une_heure_remplace_la_proposition_en_attente(): void
    {
        $rdv = $this->rdv('2026-11-18 10:00');
        $this->actingAs($this->proprietaire, 'garage')
            ->put(route('garage.rendez-vous.update', $rdv), $this->formulaire(['date' => '2026-11-19', 'heure' => '14:00', 'mode' => 'proposer']));

        // Changer la durée sans changer l'heure, tant que le client n'a pas répondu : refusé.
        $this->put(route('garage.rendez-vous.update', $rdv), $this->formulaire(['date' => '2026-11-18', 'heure' => '10:00', 'mode' => 'appliquer', 'duree' => 90]))
            ->assertSessionHasErrors('heure');

        $this->put(route('garage.rendez-vous.update', $rdv), $this->formulaire(['date' => '2026-11-20', 'heure' => '09:00', 'mode' => 'appliquer']))->assertSessionHasNoErrors();

        $this->assertSame([StatutRendezVous::Confirme, '2026-11-20 09:00'], [$rdv->fresh()->status, $rdv->fresh()->starts_at->format('Y-m-d H:i')]);
        $this->assertSame('retiree', AppointmentProposal::query()->sole()->status);
    }

    // ------------------------------------------------------------------ terminer, absent

    public function test_terminer_met_a_jour_le_kilometrage_et_la_vidange(): void
    {
        $rdv = $this->rdv('2026-11-16 08:00');
        $avance = $this->rdv('2026-11-18 10:00');
        $this->actingAs($this->proprietaire, 'garage');

        $this->post(route('garage.rendez-vous.terminer', $avance), ['kilometrage' => '125 000'])
            ->assertSessionHas('erreur', fn ($m) => str_starts_with($m, 'Ce rendez-vous n\'a pas encore eu lieu'));

        $this->post(route('garage.rendez-vous.terminer', $rdv), [])->assertSessionHasErrorsIn('terminer', 'kilometrage');
        $this->post(route('garage.rendez-vous.terminer', $rdv), ['kilometrage' => '119000'])
            ->assertSessionHasErrorsIn('terminer', ['kilometrage' => 'C\'est moins que le dernier relevé (120 000 km). Vérifiez le compteur, puis cochez « je confirme ».']);
        $this->assertSame(StatutRendezVous::Confirme, $rdv->fresh()->status);

        $this->post(route('garage.rendez-vous.terminer', $rdv), ['kilometrage' => '125 400', 'vidange' => '1'])->assertRedirect(route('garage.rendez-vous.show', $rdv));

        $this->assertSame([StatutRendezVous::Termine, 125400], [$rdv->fresh()->status, $rdv->fresh()->mileage_at_service]);
        $this->vehicule->refresh();
        $this->assertSame([125400, '2026-11-16', 125400], [$this->vehicule->mileage, $this->vehicule->oil_last_change_date->toDateString(), $this->vehicule->oil_last_change_km]);
        $this->assertSame(['vehicule' => ['kilometrage', 'vidange']], $rdv->evenements()->first()->changes);
    }

    public function test_un_kilometrage_plus_bas_passe_une_fois_confirme(): void
    {
        $rdv = $this->rdv('2026-11-16 08:00');

        $this->actingAs($this->proprietaire, 'garage')->post(route('garage.rendez-vous.terminer', $rdv), ['kilometrage' => '12000', 'confirmer_km' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(12000, $this->vehicule->fresh()->mileage);
        $this->assertNull($this->vehicule->fresh()->oil_last_change_km);
    }

    public function test_absent_seulement_une_fois_l_heure_passee(): void
    {
        $plusTard = $this->rdv('2026-11-16 15:00');
        $passe = $this->rdv('2026-11-16 08:00');
        $this->actingAs($this->proprietaire, 'garage');

        $this->post(route('garage.rendez-vous.absent', $plusTard))->assertSessionHas('erreur');
        $this->post(route('garage.rendez-vous.absent', $passe))->assertRedirect(route('garage.rendez-vous.show', $passe));
        $this->assertSame(StatutRendezVous::Absent, $passe->fresh()->status);

        // Un rendez-vous en attente ne se « termine » pas : il s'accepte d'abord.
        $enAttente = $this->rdv('2026-11-14 08:00', StatutRendezVous::EnAttente);
        $this->post(route('garage.rendez-vous.terminer', $enAttente), ['kilometrage' => '130000'])
            ->assertSessionHas('erreur', 'Seul un rendez-vous confirmé peut être marqué terminé : acceptez-le d\'abord.');
    }

    // ------------------------------------------------------------------ écrans

    public function test_la_route_du_jour_et_la_fiche(): void
    {
        $aujourdhui = $this->rdv('2026-11-16 14:00', StatutRendezVous::Confirme, ['internal_notes' => 'Chien dans la cour.']);
        $this->rdv('2026-11-17 10:00');

        $this->actingAs($this->proprietaire, 'garage')->get(route('garage.tableau-de-bord'))->assertOk()
            ->assertSee('La route du jour')->assertSee('14 h · '.$this->client->nomComplet())
            ->assertSee('https://www.google.com/maps/dir/?api=1&amp;destination='.rawurlencode('4521, rue Fabre, Montréal, QC H2J 3V6'), false);

        $this->get(route('garage.rendez-vous.show', $aujourdhui))->assertOk()
            ->assertSee('Chien dans la cour.')->assertSee('Marquer terminé')->assertSee('Journal du rendez-vous');

        // Le client ne voit jamais les notes internes.
        $this->actingAs($this->client, 'client')->get(route('client.rendez-vous.show', $aujourdhui->ref))->assertOk()->assertDontSee('Chien dans la cour.');
    }

    public function test_la_liste_cherche_par_client_et_reference(): void
    {
        $mien = $this->rdv('2026-11-18 10:00');
        $autre = Appointment::factory()->a('2026-11-19 10:00')->create(['service_id' => $this->huile->id]);
        $this->actingAs($this->proprietaire, 'garage');

        $this->get(route('garage.rendez-vous', ['q' => $this->client->last_name]))->assertSee($mien->ref)->assertDontSee($autre->ref);
        $this->get(route('garage.rendez-vous', ['q' => $autre->ref]))->assertSee($autre->ref)->assertDontSee($mien->ref);
        $this->get(route('garage.rendez-vous', ['periode' => 'passes']))->assertDontSee($mien->ref);
    }

    // ------------------------------------------------------------------ outils

    private function rdv(string $debut, StatutRendezVous $statut = StatutRendezVous::Confirme, array $autres = []): Appointment
    {
        return Appointment::factory()->for($this->client)->a($debut)->create($autres + self::ADRESSE + [
            'service_id' => $this->huile->id, 'vehicle_id' => $this->vehicule->id, 'status' => $statut, 'price_cents' => 9000,
        ]);
    }

    private function manuel(): Service
    {
        $service = Service::query()->where('slug', '!=', 'changement-d-huile')->where('approval_mode', 'manuelle')->first()
            ?? Service::query()->where('slug', '!=', 'changement-d-huile')->first();
        $service->forceFill(['approval_mode' => 'manuelle', 'is_active' => true, 'suspended_until' => null])->save();

        return $service;
    }

    /** @param  array<string, string|int>  $autres */
    private function formulaire(array $autres = []): array
    {
        return $autres + [
            'client' => $this->client->ref,
            'service' => 'changement-d-huile',
            'vehicule' => $this->vehicule->ref,
            'address_line' => '4521, rue Fabre',
            'city' => 'Montréal',
            'postal_code' => 'h2j3v6',
            'date' => '2026-11-18',
            'heure' => '10:00',
            'duree' => 60,
        ];
    }
}
