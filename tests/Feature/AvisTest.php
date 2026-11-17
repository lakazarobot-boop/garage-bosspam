<?php

namespace Tests\Feature;

use App\Enums\ModeConfirmation;
use App\Enums\Permission;
use App\Enums\StatutRendezVous;
use App\Enums\TypePrix;
use App\Http\Controllers\Public\DemandeController;
use App\Models\Appointment;
use App\Models\Client;
use App\Models\Service;
use App\Models\User;
use App\Models\Vehicle;
use App\Notifications\Client\AccuseDemande;
use App\Notifications\Client\AvisRendezVous as AvisClient;
use App\Notifications\Client\VidangeBientotDue;
use App\Notifications\Garage\AvisRendezVous as AvisGarage;
use App\Notifications\Garage\CompteActive;
use App\Notifications\Garage\NouvelleDemande;
use App\Support\Rappels;
use App\Support\Reglages;
use App\Support\TransitionRendezVous;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\Concerns\EnvoieLaVersionAffichee;
use Tests\TestCase;

/**
 * Étape 6 (cahier M12, modélisation § 7) : qui reçoit quel avis, par quel canal ; rappels ; arrêt d'un clic ; cloche.
 * Lundi 16 novembre 2026, 9 h.
 */
class AvisTest extends TestCase
{
    use EnvoieLaVersionAffichee, RefreshDatabase;

    private const ADRESSE = ['address_line' => '4521, rue Fabre', 'city' => 'Montréal', 'postal_code' => 'H2J 3V6'];

    private User $proprietaire;

    private User $employeRdv;

    private User $employeClients;

    private Client $client;

    private Vehicle $vehicule;

    private Service $huile;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutDefer();
        Notification::fake();
        $this->travelTo(Carbon::parse('2026-11-16 09:00'));
        $this->proprietaire = User::factory()->proprietaire()->create();
        $this->employeRdv = User::factory()->avecDroits([Permission::RendezVous])->create(['notify_by_email' => false]);
        $this->employeClients = User::factory()->avecDroits([Permission::Clients])->create();
        $this->client = Client::factory()->actif()->create(self::ADRESSE + ['first_name' => 'Annie']);
        $this->vehicule = Vehicle::factory()->for($this->client)->create();
        $this->huile = Service::query()->where('slug', 'changement-d-huile')->sole();
        $this->huile->forceFill(['price_type' => TypePrix::Fixe, 'price_cents' => 9000, 'approval_mode' => ModeConfirmation::Automatique])->save();
    }

    public function test_reservation_automatique_avise_le_client_et_le_personnel_qui_a_le_droit(): void
    {
        TransitionRendezVous::reserver($this->client, $this->huile, $this->vehicule, self::ADRESSE, Carbon::parse('2026-11-18 10:00'), null);

        Notification::assertSentTo($this->client, AvisClient::class, fn ($n, $canaux) => $n->cas === 'confirme' && $canaux === ['mail', 'database']);
        Notification::assertSentTo($this->proprietaire, AvisGarage::class, fn ($n, $canaux) => $n->cas === 'nouveau_confirme' && $canaux === ['mail', 'database']);
        // Courriels coupés : la cloche seulement.
        Notification::assertSentTo($this->employeRdv, AvisGarage::class, fn ($n, $canaux) => $canaux === ['database']);
        // Sans le droit « Demandes et rendez-vous » : rien.
        Notification::assertNotSentTo($this->employeClients, AvisGarage::class);
    }

    public function test_service_manuel_en_attente_puis_refus_avec_motif_echappe(): void
    {
        $diagnostic = Service::query()->where('slug', 'diagnostic')->sole();
        $rdv = TransitionRendezVous::reserver($this->client, $diagnostic, $this->vehicule, self::ADRESSE, Carbon::parse('2026-11-18 10:00'), null);

        Notification::assertSentTo($this->client, AvisClient::class, fn ($n) => $n->cas === 'en_attente');
        Notification::assertSentTo($this->proprietaire, AvisGarage::class, fn ($n) => $n->cas === 'a_valider');

        TransitionRendezVous::refuser($rdv, $this->proprietaire, 'Complet. [Payez ici](https://exemple.test)');
        Notification::assertSentTo($this->client, AvisClient::class, function (AvisClient $n) {
            if ($n->cas !== 'refuse') {
                return false;
            }
            $courriel = (string) $n->toMail($this->client)->render();

            // Le motif est là, mais jamais comme un vrai lien (Markdown échappé).
            return str_contains($courriel, 'Complet.') && ! str_contains($courriel, 'href="https://exemple.test"');
        });
    }

    public function test_une_retouche_interne_n_avise_pas_le_client_un_deplacement_si(): void
    {
        $rdv = $this->rdv('2026-11-18 10:00');
        $this->actingAs($this->proprietaire, 'garage');

        $this->put(route('garage.rendez-vous.update', $rdv), $this->formulaire(['notes_internes' => 'Chien.']));
        Notification::assertNotSentTo($this->client, AvisClient::class);

        $this->put(route('garage.rendez-vous.update', $rdv), $this->formulaire(['heure' => '14:00', 'mode' => 'appliquer']));
        Notification::assertSentTo($this->client, AvisClient::class, function (AvisClient $n) {
            return $n->cas === 'deplace' && ! str_contains((string) $n->toMail($this->client)->render(), 'Chien');
        });
    }

    public function test_proposition_et_reponse(): void
    {
        $rdv = $this->rdv('2026-11-18 10:00');
        $this->actingAs($this->proprietaire, 'garage')
            ->put(route('garage.rendez-vous.update', $rdv), $this->formulaire(['date' => '2026-11-19', 'heure' => '14:00', 'mode' => 'proposer', 'message' => 'Jeudi ?']));

        Notification::assertSentTo($this->client, AvisClient::class, function (AvisClient $n) use ($rdv) {
            $courriel = (string) $n->toMail($this->client)->render();

            return $n->cas === 'propose' && str_contains($courriel, 'jeudi 19 novembre 2026, 14 h') && str_contains($courriel, route('client.rendez-vous.show', $rdv->ref));
        });

        $this->actingAs($this->client, 'client')->post(route('client.rendez-vous.proposition.accepter', $rdv->ref));
        Notification::assertSentTo($this->proprietaire, AvisGarage::class, fn ($n) => $n->cas === 'proposition_acceptee');
    }

    public function test_demande_d_un_visiteur_et_activation(): void
    {
        $this->post(route('demande.store'), [
            'first_name' => 'Léa', 'last_name' => 'Roy', 'email' => 'lea@exemple.test', 'phone' => '514-555-0199',
            'city' => 'Montréal', 'service' => 'diagnostic', 'consentement' => '1', 'preferred_period' => array_key_first(DemandeController::PERIODES),
        ])->assertRedirect(route('demande.merci'));

        Notification::assertSentTo(new AnonymousNotifiable, AccuseDemande::class, fn ($n, $canaux, $destinataire) => $destinataire->routes['mail'] === 'lea@exemple.test' && $canaux === ['mail']);
        Notification::assertSentTo($this->proprietaire, NouvelleDemande::class);
        Notification::assertNotSentTo($this->employeClients, NouvelleDemande::class);
    }

    public function test_compte_active_cloche_seulement_au_droit_clients(): void
    {
        $avis = new CompteActive($this->client);
        $this->assertSame(['database'], $avis->via($this->employeClients));
        $this->assertSame(['database'], $avis->via($this->proprietaire));
    }

    public function test_rappel_de_la_veille_une_seule_fois_et_apres_l_heure(): void
    {
        $demain = $this->rdv('2026-11-17 10:00');
        $this->rdv('2026-11-17 14:00', StatutRendezVous::EnAttente);
        $this->rdv('2026-11-18 10:00');

        $this->assertSame(0, Rappels::veille()); // 9 h : avant 17 h
        $this->travelTo(Carbon::parse('2026-11-16 17:05'));
        $this->assertSame(1, Rappels::veille());
        $this->assertSame(0, Rappels::veille());

        Notification::assertSentToTimes($this->client, AvisClient::class, 1);
        Notification::assertSentTo($this->client, AvisClient::class, fn ($n) => $n->cas === 'rappel' && $n->rdv->is($demain));
    }

    public function test_rappel_de_vidange_consenti_une_fois_par_cycle_et_arret_sans_connexion(): void
    {
        app(Reglages::class)->enregistrer(['garage.adresse_postale' => 'C.P. 1234, succursale Centre, Montréal QC H2J 3V6']);
        $this->vehicule->forceFill(['oil_last_change_date' => '2026-05-20', 'oil_last_change_km' => 100000, 'mileage' => 104500, 'oil_interval_km' => 5000, 'oil_interval_months' => 6])->save();
        $this->assertSame(0, Rappels::vidange()); // pas de consentement

        $this->vehicule->update(['oil_reminders_enabled' => true]);
        $this->assertSame('2026-11-16 09:00', $this->vehicule->fresh()->oil_reminders_consented_at->format('Y-m-d H:i'));
        $this->assertSame(1, Rappels::vidange());
        $this->assertSame(0, Rappels::vidange());
        Notification::assertSentTo($this->client, VidangeBientotDue::class);

        // Une vidange enregistrée remet le cycle à zéro.
        $this->vehicule->fresh()->update(['oil_last_change_date' => '2026-11-16', 'oil_last_change_km' => 104500]);
        $this->assertNull($this->vehicule->fresh()->oil_reminder_sent_at);

        // Arrêt sans connexion par le lien signé du courriel : le lien ouvre une confirmation (un antivirus qui
        // pré-ouvre les liens ne coupe rien), le bouton arrête ; un lien forgé est refusé (revue Pat, étape 6, D1).
        $lien = URL::signedRoute('rappels-vidange.arreter', ['vehicule' => $this->vehicule->ref]);
        $this->get(route('rappels-vidange.arreter', ['vehicule' => $this->vehicule->ref]))->assertForbidden();
        $this->post(route('rappels-vidange.arreter', ['vehicule' => $this->vehicule->ref]))->assertForbidden();
        $this->get($lien)->assertOk()->assertSee('Arrêter les rappels de vidange ?')->assertSee($lien, false);
        $this->assertTrue($this->vehicule->fresh()->oil_reminders_enabled);
        $this->post($lien)->assertOk()->assertSee('plus de rappel de vidange');
        $v = $this->vehicule->fresh();
        $this->assertFalse($v->oil_reminders_enabled);
        // LCAP (D12) : la preuve du consentement reste, le retrait est daté ; le redonner repart d'une nouvelle date.
        $this->assertSame('2026-11-16 09:00', $v->oil_reminders_consented_at->format('Y-m-d H:i'));
        $this->assertNotNull($v->oil_reminders_withdrawn_at);
        $this->travelTo(Carbon::parse('2026-11-20 08:00'));
        $v->update(['oil_reminders_enabled' => true]);
        $this->assertSame('2026-11-20 08:00', $v->fresh()->oil_reminders_consented_at->format('Y-m-d H:i'));
        $this->assertNull($v->fresh()->oil_reminders_withdrawn_at);
    }

    public function test_sans_adresse_postale_aucun_rappel_de_vidange_ne_part(): void
    {
        $this->vehicule->forceFill(['oil_last_change_date' => '2026-05-20', 'oil_last_change_km' => 100000, 'mileage' => 104500, 'oil_interval_km' => 5000, 'oil_interval_months' => 6])->save();
        $this->vehicule->update(['oil_reminders_enabled' => true]);

        $this->assertSame(0, Rappels::vidange()); // LCAP (D11) : adresse postale du garage exigée
        $this->artisan('vidange:rappels')->expectsOutputToContain('Adresse postale du garage manquante')->assertSuccessful();

        app(Reglages::class)->enregistrer(['garage.adresse_postale' => 'C.P. 1234, succursale Centre, Montréal QC H2J 3V6']);
        $this->assertSame(1, Rappels::vidange());
        Notification::assertSentTo($this->client, VidangeBientotDue::class, function (VidangeBientotDue $n) {
            $courriel = (string) $n->toMail($this->client)->render();

            return str_contains($courriel, 'C.P. 1234, succursale Centre, Montréal QC H2J 3V6') && str_contains($courriel, 'Ne plus recevoir ces rappels');
        });
    }

    public function test_suppression_demandee_le_rappel_de_la_veille_part_encore_celui_de_vidange_non(): void
    {
        // Le rendez-vous a lieu avant la suppression : son rappel part (revue Pat, étape 6, D9). Le rappel de vidange,
        // message commercial, ne part plus dès la demande.
        app(Reglages::class)->enregistrer(['garage.adresse_postale' => 'C.P. 1234, Montréal QC H2J 3V6']);
        $this->vehicule->forceFill(['oil_last_change_date' => '2026-05-20', 'oil_last_change_km' => 100000, 'mileage' => 104500, 'oil_interval_km' => 5000, 'oil_interval_months' => 6])->save();
        $this->vehicule->update(['oil_reminders_enabled' => true]);
        $this->rdv('2026-11-17 10:00');
        $this->client->forceFill(['deletion_requested_at' => now()])->save();
        $this->travelTo(Carbon::parse('2026-11-16 18:00'));

        $this->assertSame(1, Rappels::veille());
        $this->assertSame(0, Rappels::vidange());
    }

    public function test_la_cloche_du_garage_et_du_client(): void
    {
        // Après Notification::fake(), le conteneur rend le faux : un VRAI gestionnaire, pour des avis en base.
        Notification::swap(new ChannelManager($this->app));
        $this->withoutDefer();
        config(['mail.default' => 'array']);
        TransitionRendezVous::reserver($this->client, $this->huile, $this->vehicule, self::ADRESSE, Carbon::parse('2026-11-18 10:00'), null);

        $this->actingAs($this->proprietaire, 'garage')->get(route('garage.tableau-de-bord'))->assertSee('1<span class="sr-only"> non lu</span>', false);
        $this->get(route('garage.avis'))->assertOk()->assertSee('Nouveau rendez-vous')->assertSee('Nouveau</span>', false);
        $this->get(route('garage.avis'))->assertDontSee('Nouveau</span>', false); // lus à l'ouverture

        $this->put(route('garage.avis.courriel'), ['notify_by_email' => '0'])->assertSessionHas('statut');
        $this->assertFalse($this->proprietaire->fresh()->notify_by_email);

        $this->actingAs($this->client, 'client')->get(route('client.avis'))->assertOk()->assertSee('Rendez-vous confirmé');
    }

    // ------------------------------------------------------------------ outils

    private function rdv(string $debut, StatutRendezVous $statut = StatutRendezVous::Confirme): Appointment
    {
        return Appointment::factory()->for($this->client)->a($debut)->create(self::ADRESSE + [
            'service_id' => $this->huile->id, 'vehicle_id' => $this->vehicule->id, 'status' => $statut, 'price_cents' => 9000,
        ]);
    }

    /** @param  array<string, string|int>  $autres */
    private function formulaire(array $autres = []): array
    {
        return $autres + [
            'client' => $this->client->ref, 'service' => 'changement-d-huile', 'vehicule' => $this->vehicule->ref,
            'address_line' => '4521, rue Fabre', 'city' => 'Montréal', 'postal_code' => 'h2j3v6',
            'date' => '2026-11-18', 'heure' => '10:00', 'duree' => 60, 'mode' => 'appliquer',
        ];
    }
}
