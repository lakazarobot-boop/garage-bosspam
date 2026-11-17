<?php

namespace Tests\Feature;

use App\Enums\ModeConfirmation;
use App\Enums\Permission;
use App\Enums\StatutRendezVous;
use App\Enums\TypePrix;
use App\Exceptions\SuppressionEnCours;
use App\Http\Controllers\Public\DemandeController;
use App\Models\ActivityLog;
use App\Models\Appointment;
use App\Models\AppointmentProposal;
use App\Models\Client;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Models\UserPermission;
use App\Models\Vehicle;
use App\Notifications\Client\AccuseDemande;
use App\Notifications\Client\AvisConservation;
use App\Notifications\Client\AvisPolitique;
use App\Notifications\Client\AvisRendezVous as AvisClient;
use App\Notifications\Client\VidangeBientotDue;
use App\Notifications\Garage\AvisRendezVous as AvisGarage;
use App\Notifications\Garage\RendezVousRetires;
use App\Support\Conservation;
use App\Support\Destruction;
use App\Support\PiecesJointes;
use App\Support\Rappels;
use App\Support\Reglages;
use App\Support\TransitionRendezVous;
use Illuminate\Cache\RateLimiter;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Tests\Concerns\EnvoieLaVersionAffichee;
use Tests\TestCase;

/**
 * Revue Pat, étape 6 (2026-11-17) : les 19 défauts corrigés (D1 à D19), un test par défaut, chacun dans le cas exact
 * où Pat l'a prouvé. Les preuves de Pat, rejouées après correctifs, échouent toutes pour la bonne raison (voir la fiche
 * « 🔍 Revue Pat — Étape 6 » dans la voûte). Lundi 16 novembre 2026, 9 h.
 */
class RevueSecuriteEtape6Test extends TestCase
{
    use EnvoieLaVersionAffichee, RefreshDatabase;

    private const ADRESSE = ['address_line' => '4521, rue Fabre', 'city' => 'Montréal', 'postal_code' => 'H2J 3V6'];

    private const CASE_POSTALE = 'C.P. 1234, succursale Centre, Montréal QC H2J 3V6';

    private User $proprietaire;

    private Client $client;

    private Vehicle $vehicule;

    private Service $huile;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->withoutDefer();
        $this->travelTo(Carbon::parse('2026-11-16 09:00'));
        $this->proprietaire = User::factory()->proprietaire()->create();
        $this->client = Client::factory()->actif()->create(self::ADRESSE + ['first_name' => 'Annie', 'last_name' => 'Tremblay', 'password' => 'mot-de-passe-123']);
        $this->vehicule = Vehicle::factory()->for($this->client)->create();
        $this->huile = Service::query()->where('slug', 'changement-d-huile')->sole();
        $this->huile->forceFill(['price_type' => TypePrix::Fixe, 'price_cents' => 9000, 'approval_mode' => ModeConfirmation::Automatique])->save();
    }

    /** D1 — Le lien signé arrête les rappels même si le client (ou un autre) est connecté ; confirmation par un bouton. */
    public function test_d1_lien_d_arret_operant_connecte_ou_non(): void
    {
        $this->vehicule->update(['oil_reminders_enabled' => true]);
        $lien = URL::signedRoute('rappels-vidange.arreter', ['vehicule' => $this->vehicule->ref]);

        $this->actingAs($this->client, 'client')->get($lien)->assertOk()->assertSee('Arrêter les rappels de vidange ?');
        $this->assertTrue($this->vehicule->fresh()->oil_reminders_enabled); // ouvrir le lien ne coupe rien (antivirus)

        $this->post($lien)->assertOk()->assertSee('plus de rappel de vidange');
        $this->assertFalse($this->vehicule->fresh()->oil_reminders_enabled);

        // Une fois arrêtés, le lien le dit, sans bouton.
        $this->get($lien)->assertOk()->assertSee('plus de rappel de vidange')->assertDontSee('Arrêter les rappels de vidange ?');
    }

    /** D2 — L'avis des 35 mois n'est marqué qu'après un envoi réussi ; en échec, il est réessayé et le compte reste. */
    public function test_d2_avis_en_echec_jamais_de_destruction_sans_avis_parti(): void
    {
        $this->panneDeCourriel();
        $vieux = Client::factory()->actif()->create();
        $vieux->forceFill(['last_activity_at' => Carbon::parse('2023-12-10')])->saveQuietly();

        $passage = Conservation::aviser();
        $this->assertSame(['avis' => 0, 'avis_en_echec' => 1], $passage['counts']);
        $this->assertCount(1, $passage['errors']);
        $this->assertStringNotContainsString($vieux->email, (string) json_encode($passage));
        $this->assertNull($vieux->fresh()->retention_notice_sent_at);

        $this->travelTo(Carbon::parse('2026-12-17 04:00'));
        $this->assertSame(0, Conservation::purger()['counts']['comptes_inactifs']);
        $this->assertNotNull(Client::query()->find($vieux->id)); // jamais détruit sans avis parti

        // La nuit suivante, le courriel repart : l'avis est marqué, la purge attendra 30 jours de plus.
        config(['mail.default' => 'array']);
        $this->assertSame(['avis' => 1], Conservation::aviser()['counts']);
        $this->assertNotNull($vieux->fresh()->retention_notice_sent_at);
    }

    /** D3 — Le courriel des avis exige les deux cases : celle du propriétaire et celle de l'employé. */
    public function test_d3_courriel_des_avis_selon_le_proprietaire_et_l_employe(): void
    {
        Notification::fake();
        $coupeParLeProprietaire = User::factory()->avecDroits([Permission::RendezVous])->create(['receives_emails' => false]);
        $coupeParLui = User::factory()->avecDroits([Permission::RendezVous])->create();
        $coupeParLui->forceFill(['notify_by_email' => false])->save();
        $tousDeux = User::factory()->avecDroits([Permission::RendezVous])->create();

        TransitionRendezVous::reserver($this->client, $this->huile, $this->vehicule, self::ADRESSE, Carbon::parse('2026-11-18 10:00'), null);

        Notification::assertSentTo($coupeParLeProprietaire, AvisGarage::class, fn ($n, $canaux) => $canaux === ['database']);
        Notification::assertSentTo($coupeParLui, AvisGarage::class, fn ($n, $canaux) => $canaux === ['database']);
        Notification::assertSentTo($tousDeux, AvisGarage::class, fn ($n, $canaux) => $canaux === ['mail', 'database']);

        // Sa page « Avis » le lui dit, sans case qu'il ne pourrait pas cocher.
        $this->actingAs($coupeParLeProprietaire, 'garage')->get(route('garage.avis'))->assertOk()
            ->assertSee('dans la cloche seulement, sans courriel')->assertDontSee('name="notify_by_email"', false);
    }

    /** D4 — La destruction emporte le jeton « mot de passe oublié » ; les jetons expirés sont purgés chaque nuit. */
    public function test_d4_jeton_de_mot_de_passe_detruit_avec_le_client(): void
    {
        $courriel = $this->client->email;
        Password::broker('clients')->createToken($this->client);
        $autre = Client::factory()->actif()->create();
        Password::broker('clients')->createToken($autre);

        Destruction::client($this->client);

        $this->assertFalse(DB::table('client_password_reset_tokens')->where('email', $courriel)->exists());
        $this->assertTrue(DB::table('client_password_reset_tokens')->where('email', $autre->email)->exists()); // pas celui d'un autre
        $taches = collect(app(Schedule::class)->events())->map(fn ($e) => (string) $e->command)->implode(' | ');
        $this->assertStringContainsString('auth:clear-resets clients', $taches);
        $this->assertStringContainsString('auth:clear-resets users', $taches);
    }

    /** D5 — Un rendez-vous déplacé après son rappel en reçoit un nouveau, la veille de sa nouvelle date. */
    public function test_d5_rappel_rearme_apres_un_deplacement(): void
    {
        Notification::fake();
        $rdv = $this->rdv('2026-11-17 10:00');

        $this->travelTo(Carbon::parse('2026-11-16 17:05'));
        $this->assertSame(1, Rappels::veille());

        $this->actingAs($this->proprietaire, 'garage')
            ->put(route('garage.rendez-vous.update', $rdv), $this->formulaire(['date' => '2026-11-19', 'heure' => '14:00']))
            ->assertSessionHasNoErrors();
        $this->assertNull($rdv->fresh()->reminder_sent_at);

        $this->travelTo(Carbon::parse('2026-11-18 17:05'));
        $this->assertSame(1, Rappels::veille());
        Notification::assertSentToTimes($this->client, AvisClient::class, 3); // rappel, « déplacé », nouveau rappel

        // Une retouche qui ne change pas l'heure ne réarme rien.
        $rdv->refresh()->forceFill(['internal_notes' => 'Portail à gauche'])->save();
        $this->assertNotNull($rdv->fresh()->reminder_sent_at);
    }

    /** D6 — « Au plus tard le 16 décembre » : la suppression demandée un 16 novembre à 9 h est faite le 16 décembre. */
    public function test_d6_suppression_faite_le_jour_annonce(): void
    {
        Notification::fake();
        $this->actingAs($this->client, 'client')->post(route('client.suppression'), ['mot_de_passe_suppression' => 'mot-de-passe-123'])
            ->assertSessionHas('statut', fn ($m) => str_contains($m, 'au plus tard le mercredi 16 décembre 2026'));

        $this->travelTo(Carbon::parse('2026-12-15 04:00'));
        $this->assertSame(0, Conservation::purger()['counts']['suppressions_demandees']); // pas avant

        $this->travelTo(Carbon::parse('2026-12-16 04:00'));
        $this->assertSame(1, Conservation::purger()['counts']['suppressions_demandees']);
        $this->assertNull(Client::withTrashed()->find($this->client->id));
    }

    /** D7 — L'export complet du propriétaire contient tout ce qui est détenu ; la portabilité, ce qui vient du client. */
    public function test_d7_export_complet_et_portabilite(): void
    {
        $rdv = $this->rdv('2026-11-18 10:00');
        $rdv->forceFill(['price_shown' => false, 'price_cents' => 98765])->save();
        AppointmentProposal::query()->forceCreate(['appointment_id' => $rdv->id, 'proposed_by_user_id' => $this->proprietaire->id,
            'starts_at' => '2026-11-19 14:00', 'ends_at' => '2026-11-19 15:00', 'message' => 'Code du portail 4321 ?', 'status' => 'en_attente']);
        $photoJetee = PiecesJointes::enregistrer(UploadedFile::fake()->image('plaque.jpg'), $this->vehicule);
        $photoJetee->delete(); // corbeille : encore détenue 30 jours
        $demande = new ServiceRequest;
        $demande->forceFill(['first_name' => 'Annie', 'last_name' => 'Tremblay', 'email' => 'ancienne@exemple.test', 'phone' => '438-555-0142',
            'city' => 'Laval', 'consent_at' => now(), 'privacy_policy_version' => 'v1', 'status' => 'convertie', 'client_id' => $this->client->id,
            'last_exchange_at' => now(), 'refusal_reason' => 'Motif propre au garage'])->save();
        $photoDemande = PiecesJointes::enregistrer(UploadedFile::fake()->image('voyant.jpg'), $demande);
        $this->actingAs($this->client, 'client')->post(route('client.suppression'), ['mot_de_passe_suppression' => 'mot-de-passe-123']);

        $complet = $this->actingAs($this->proprietaire, 'garage')->get(route('garage.clients.donnees', $this->client))->assertOk()->getContent();
        foreach (['98765', 'Code du portail', $photoJetee->ref, '438-555-0142', 'ancienne@exemple.test', 'Laval', $photoDemande->ref,
            'Motif propre au garage', 'journal_d_activite', 'a demandé la suppression de son compte'] as $present) {
            $this->assertStringContainsString($present, $complet);
        }

        $portabilite = $this->actingAs($this->client, 'client')->get(route('client.donnees.json'))->assertOk()->getContent();
        foreach (['Code du portail', $photoJetee->ref, '438-555-0142', 'ancienne@exemple.test', 'Laval', $photoDemande->ref] as $present) {
            $this->assertStringContainsString($present, $portabilite);
        }
        foreach (['98765', 'Motif propre au garage', 'notes_internes', 'journal_d_activite'] as $absent) {
            $this->assertStringNotContainsString($absent, $portabilite);
        }
    }

    /** D8 — L'avis des 35 mois dit à chacun comment garder son dossier ; le garage peut le garder pour qui a répondu. */
    public function test_d8_avis_selon_le_statut_et_dossier_garde_par_le_garage(): void
    {
        Notification::fake();
        $invite = Client::factory()->create();
        $actif = Client::factory()->actif()->create();
        foreach ([$invite, $actif] as $c) {
            $c->forceFill(['last_activity_at' => Carbon::parse('2023-12-10')])->saveQuietly();
        }

        Conservation::aviser();

        Notification::assertSentTo($invite, AvisConservation::class, function (AvisConservation $n) use ($invite) {
            $courriel = (string) $n->toMail($invite)->render();

            return str_contains($courriel, 'répondez à ce courriel ou appelez-nous') && ! str_contains($courriel, 'Me connecter')
                && str_contains($courriel, 'n\'a pas été utilisé') && ! str_contains($courriel, 'servi à rien');
        });
        Notification::assertSentTo($actif, AvisConservation::class, fn (AvisConservation $n) => str_contains((string) $n->toMail($actif)->render(), 'il suffit de vous connecter'));

        // L'invité a appelé : le propriétaire garde son dossier, depuis la page « Conservation ».
        $this->actingAs($this->proprietaire, 'garage')->get(route('garage.conservation'))->assertOk()->assertSee('il ne peut pas se connecter');
        $this->post(route('garage.conservation.garder', $invite))->assertRedirect(route('garage.conservation'));
        $this->assertNull($invite->fresh()->retention_notice_sent_at);
        $this->assertSame('2026-11-16 09:00', $invite->fresh()->last_activity_at->format('Y-m-d H:i'));
        $this->assertSame(1, ActivityLog::query()->where('action', 'client.dossier_garde')->count());

        // Rien à garder pour un client non avisé ; pas pour un employé.
        $this->post(route('garage.conservation.garder', $this->client))->assertNotFound();
        $employe = User::factory()->avecDroits([Permission::Clients, Permission::RendezVous])->create();
        $this->actingAs($employe, 'garage')->post(route('garage.conservation.garder', $actif))->assertForbidden();
    }

    /** D9 — Suppression demandée : plus de nouveau rendez-vous ; un rendez-vous à venir détruit avec le compte est annoncé au garage. */
    public function test_d9_pas_de_reservation_pendant_une_suppression_demandee(): void
    {
        Notification::fake();
        $rdv = $this->rdv('2026-12-20 10:00');
        $this->client->forceFill(['deletion_requested_at' => Carbon::parse('2026-11-16 09:00')])->save();

        // Le client : ni la porte, ni la page de réservation.
        try {
            TransitionRendezVous::reserver($this->client, $this->huile, $this->vehicule, self::ADRESSE, Carbon::parse('2026-11-18 10:00'), null);
            $this->fail('Réservation acceptée malgré la demande de suppression.');
        } catch (SuppressionEnCours $erreur) {
            $this->assertStringContainsString('annulez d\'abord cette demande', $erreur->getMessage());
        }
        $this->actingAs($this->client, 'client')->get(route('client.reservation.nouvelle'))->assertRedirect(route('client.rendez-vous'))
            ->assertSessionHas('erreur', fn ($m) => str_contains($m, 'suppression de votre compte'));
        $this->get(route('client.rendez-vous'))->assertOk()->assertSee('annulez d\'abord la demande', false)->assertDontSee(route('client.reservation.nouvelle'));

        // Le garage non plus.
        $this->actingAs($this->proprietaire, 'garage')
            ->post(route('garage.rendez-vous.store'), $this->formulaire(['date' => '2026-11-18', 'heure' => '10:00']))
            ->assertSessionHasErrors();
        $this->assertSame(1, Appointment::query()->count());

        // Au 30e jour, le rendez-vous du 20 décembre part avec le compte : le garage le sait, sans nom.
        $this->travelTo(Carbon::parse('2026-12-16 04:00'));
        Conservation::purger();
        $this->assertNull(Appointment::withTrashed()->find($rdv->id));
        Notification::assertSentTo($this->proprietaire, RendezVousRetires::class, function (RendezVousRetires $n) {
            $texte = (string) $n->toMail($this->proprietaire)->render();

            return str_contains($texte, '20 décembre') && str_contains($texte, $this->client->ref) && ! str_contains($texte, 'Tremblay');
        });
    }

    /** D10 — La cloche suit les droits ACTUELS : retirer un droit retire les avis qui en dépendent, compte compris. */
    public function test_d10_cloche_filtree_par_les_droits_actuels(): void
    {
        Notification::swap(new ChannelManager($this->app));
        config(['mail.default' => 'array']);
        $employe = User::factory()->avecDroits([Permission::RendezVous, Permission::Calendrier])->create();
        TransitionRendezVous::reserver($this->client, $this->huile, $this->vehicule, self::ADRESSE, Carbon::parse('2026-11-18 10:00'), null);
        $this->assertSame('rendez_vous', json_decode(DB::table('notifications')->where('notifiable_id', $employe->id)->value('data'), true)['droit']);

        UserPermission::query()->where('user_id', $employe->id)->where('permission', Permission::RendezVous->value)->delete();

        $this->actingAs($employe->fresh(), 'garage');
        $this->get(route('garage.tableau-de-bord'))->assertOk()->assertDontSee('non lu');
        $this->get(route('garage.avis'))->assertOk()->assertDontSee('Annie Tremblay');
        $this->actingAs($this->proprietaire, 'garage')->get(route('garage.avis'))->assertOk()->assertSee('Annie Tremblay a réservé');

        // Le droit rendu, l'avis revient (il n'a pas été marqué lu en son absence).
        UserPermission::query()->forceCreate(['user_id' => $employe->id, 'permission' => Permission::RendezVous->value]);
        $this->actingAs($employe->fresh(), 'garage')->get(route('garage.avis'))->assertOk()->assertSee('Annie Tremblay a réservé');
    }

    /** D11 — LCAP : le rappel de vidange porte l'adresse postale réglée ; sans elle, il ne part pas. */
    public function test_d11_adresse_postale_reglee_et_dans_le_rappel(): void
    {
        $this->actingAs($this->proprietaire, 'garage');
        $formulaire = ['nom' => 'Garage Boss PAM', 'nom_legal' => 'Boss PAM inc.', 'telephone' => '438-935-6470', 'courriel' => 'garage@exemple.test', 'zone' => 'Grand Montréal'];
        $this->put(route('garage.parametres.garage.update'), $formulaire + ['adresse_postale' => 'www.arnaque.example'])->assertSessionHasErrors('adresse_postale');
        $this->put(route('garage.parametres.garage.update'), $formulaire + ['adresse_postale' => '[Payez](https://x.example)'])->assertSessionHasErrors('adresse_postale');
        $this->put(route('garage.parametres.garage.update'), $formulaire + ['adresse_postale' => self::CASE_POSTALE])->assertSessionHasNoErrors();
        $this->assertSame(self::CASE_POSTALE, reglage('garage.adresse_postale'));

        $courriel = (string) (new VidangeBientotDue($this->vehicule))->toMail($this->client)->render();
        $this->assertStringContainsString(self::CASE_POSTALE, $courriel);
        $this->assertStringContainsString('Ne plus recevoir ces rappels', $courriel);
    }

    /** D12 — LCAP : retirer le consentement garde sa date et date le retrait. */
    public function test_d12_preuve_du_consentement_gardee_au_retrait(): void
    {
        Notification::fake();
        app(Reglages::class)->enregistrer(['garage.adresse_postale' => self::CASE_POSTALE]);
        $this->vehicule->forceFill(['oil_last_change_date' => '2026-05-20', 'oil_last_change_km' => 100000, 'mileage' => 104500, 'oil_interval_km' => 5000, 'oil_interval_months' => 6])->save();
        $this->vehicule->update(['oil_reminders_enabled' => true]);
        $this->assertSame(1, Rappels::vidange());

        $this->travelTo(Carbon::parse('2026-11-20 08:00'));
        $this->post(URL::signedRoute('rappels-vidange.arreter', ['vehicule' => $this->vehicule->ref]))->assertOk();

        $v = $this->vehicule->fresh();
        $this->assertSame('2026-11-16 09:00', $v->oil_reminders_consented_at->format('Y-m-d H:i'));
        $this->assertSame('2026-11-20 08:00', $v->oil_reminders_withdrawn_at->format('Y-m-d H:i'));
    }

    /** D13 — Une demande en attente à laquelle le garage applique une heure devient confirmée : le courriel le dit. */
    public function test_d13_deplace_et_confirme_le_dit(): void
    {
        Notification::fake();
        $rdv = $this->rdv('2026-11-18 10:00', StatutRendezVous::EnAttente);

        $this->actingAs($this->proprietaire, 'garage')
            ->put(route('garage.rendez-vous.update', $rdv), $this->formulaire(['heure' => '14:00']))->assertSessionHasNoErrors();

        $this->assertSame(StatutRendezVous::Confirme, $rdv->fresh()->status);
        Notification::assertSentTo($this->client, AvisClient::class, fn (AvisClient $n) => $n->cas === 'deplace_confirme'
            && str_contains((string) $n->toMail($this->client)->render(), 'Votre rendez-vous est confirmé, avec des changements'));

        // Déjà confirmé : « modifié », comme avant.
        $confirme = $this->rdv('2026-11-19 10:00');
        $this->put(route('garage.rendez-vous.update', $confirme), $this->formulaire(['date' => '2026-11-19', 'heure' => '15:00']))->assertSessionHasNoErrors();
        Notification::assertSentTo($this->client, AvisClient::class, fn (AvisClient $n) => $n->cas === 'deplace' && $n->rdv->is($confirme));
    }

    /** D14 — Le formulaire public n'accepte qu'un nom ; l'accusé de réception ne reprend aucun texte saisi. */
    public function test_d14_accuse_de_reception_sans_texte_saisi(): void
    {
        Notification::fake();
        $demande = fn (string $prenom) => $this->post(route('demande.store'), [
            'first_name' => $prenom, 'last_name' => 'O\'Neil-Côté', 'email' => 'victime@exemple.test', 'phone' => '514-555-0199',
            'city' => 'Montréal', 'service' => 'diagnostic', 'consentement' => '1', 'preferred_period' => array_key_first(DemandeController::PERIODES),
        ]);

        $demande('Gagnez 500 $ sur www.arnaque.example')->assertSessionHasErrors('first_name');
        Notification::assertNothingSent();

        $demande('Marie-Ève J.')->assertRedirect(route('demande.merci'));
        Notification::assertSentTo(new AnonymousNotifiable, AccuseDemande::class, function (AccuseDemande $n, $canaux, $destinataire) {
            $courriel = (string) $n->toMail($destinataire)->render();

            return ! str_contains($courriel, 'Marie') && ! str_contains($courriel, 'Neil') && str_contains($courriel, 'Bonjour,');
        });
    }

    /** D15 — La politique déclare les notes internes ; un changement est annoncé (bandeau, courriel une fois par version). */
    public function test_d15_politique_notes_internes_et_annonce_des_changements(): void
    {
        $this->get(route('confidentialite'))->assertOk()->assertSee('notes internes')->assertSee('bandeau');

        // Le client a consenti à une version antérieure : bandeau dans son espace, et courriel par la commande.
        Notification::fake();
        $this->client->forceFill(['privacy_policy_version' => 'v0-2026-01-01'])->save();
        $aJour = Client::factory()->actif()->create(['privacy_policy_version' => config('garage.politique_version')]);
        $this->actingAs($this->client, 'client')->get(route('client.espace'))->assertOk()
            ->assertSee('Notre politique de confidentialité change le')->assertSee('Lire la nouvelle version'); // version du 17, on est le 16
        $this->flushSession(); // auth.session garde l'empreinte du premier client connecté
        $this->actingAs($aJour, 'client')->get(route('client.espace'))->assertOk()->assertDontSee('Lire la nouvelle version');
        config(['garage.politique_date' => '2026-09-01']); // plus de 60 jours après la nouvelle version : le bandeau s'efface
        $this->flushSession();
        $this->actingAs($this->client, 'client')->get(route('client.espace'))->assertOk()->assertDontSee('Lire la nouvelle version');
        config(['garage.politique_date' => '2026-11-17']);

        $this->artisan('politique:annoncer-changement', ['resume' => 'Nouveau fournisseur de courriel, au Canada.'])
            ->expectsOutputToContain('1 client(s) à aviser')->assertSuccessful();
        Notification::assertNothingSent(); // sans --envoyer : compte seulement

        $this->artisan('politique:annoncer-changement', ['resume' => 'Nouveau fournisseur de courriel, au Canada.', '--envoyer' => true])->assertSuccessful();
        Notification::assertSentToTimes($this->client, AvisPolitique::class, 1);
        Notification::assertNotSentTo($aJour, AvisPolitique::class);
        $this->assertSame(config('garage.politique_version'), $this->client->fresh()->policy_notified_version);

        $this->artisan('politique:annoncer-changement', ['resume' => 'Nouveau fournisseur de courriel, au Canada.', '--envoyer' => true])->assertSuccessful();
        Notification::assertSentToTimes($this->client, AvisPolitique::class, 1); // jamais deux fois la même version
    }

    /** D16 — Journal quotidien gardé 365 jours ; la purge efface les fichiers de journal de plus de 12 mois. */
    public function test_d16_journaux_du_serveur_douze_mois(): void
    {
        $this->assertContains('daily', config('logging.channels.stack.channels'));
        $this->assertSame(365, (int) config('logging.channels.daily.max_files'));

        $dossier = storage_path('framework/testing/journaux-'.uniqid());
        @mkdir($dossier, 0777, true);
        config(['conservation.dossier_journaux' => $dossier]);
        file_put_contents($vieux = $dossier.'/laravel-2025-10-01.log', 'ancien');
        file_put_contents($recent = $dossier.'/laravel-2026-11-15.log', 'récent');
        touch($vieux, Carbon::parse('2025-10-01 12:00')->getTimestamp());
        touch($recent, Carbon::parse('2026-11-15 12:00')->getTimestamp());

        $this->assertSame(1, Conservation::purger()['counts']['journaux_serveur']);
        $this->assertFileDoesNotExist($vieux);
        $this->assertFileExists($recent);
        @unlink($recent);
        @rmdir($dossier);
    }

    /** D17 — Les clés du limiteur de connexion sont hachées : ni courriel ni IP en clair dans le cache. */
    public function test_d17_cles_du_limiteur_hachees(): void
    {
        config(['cache.default' => 'database', 'cache.limiter' => 'database']);
        $this->app->forgetInstance(RateLimiter::class);
        \Illuminate\Support\Facades\RateLimiter::clearResolvedInstances();

        $this->post(route('client.connexion.store'), ['email' => $this->client->email, 'password' => 'mauvais'])->assertSessionHasErrors();
        $this->post(route('garage.connexion.store'), ['email' => $this->proprietaire->email, 'password' => 'mauvais'])->assertSessionHasErrors();

        $this->assertTrue(DB::table('cache')->exists());
        foreach ([$this->client->email, $this->proprietaire->email, '127.0.0.1'] as $clair) {
            $this->assertFalse(DB::table('cache')->where('key', 'like', '%'.$clair.'%')->exists(), $clair);
        }
    }

    /** D18 — Hors du poste local, le repli d'envoi ne passe jamais par le journal. */
    public function test_d18_jamais_de_courriel_dans_le_journal_hors_local(): void
    {
        $this->assertSame(['smtp'], config('mail.mailers.failover.mailers')); // APP_ENV=testing
        $this->assertStringContainsString("env('APP_ENV') === 'local' ? ['smtp', 'log'] : ['smtp']", (string) file_get_contents(config_path('mail.php')));
    }

    /** D19 — « Mes données » : libellés accentués, montants en dollars. */
    public function test_d19_libelles_accentues_sur_mes_donnees(): void
    {
        $this->rdv('2026-11-18 10:00');

        $this->actingAs($this->client, 'client')->get(route('client.donnees'))->assertOk()
            ->assertSee('Préférence de contact')->assertSee('Dernière activité')->assertSee('Compte créé le')->assertSee('Rappels de vidange — Consentement donné le')
            ->assertSee("90,00\u{00A0}$")->assertDontSee('Preference de contact')->assertDontSee('Prix cents');
    }

    // ------------------------------------------------------------------ outils

    private function panneDeCourriel(): void
    {
        Mail::extend('panne', fn () => new class extends AbstractTransport
        {
            protected function doSend(SentMessage $message): void
            {
                throw new TransportException('Connection could not be established with host "smtp"');
            }

            public function __toString(): string
            {
                return 'panne://';
            }
        });
        config(['mail.mailers.panne' => ['transport' => 'panne'], 'mail.default' => 'panne']);
    }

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
