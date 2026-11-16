<?php

namespace Tests\Feature\Garage;

use App\Enums\ActionJournal;
use App\Enums\Permission;
use App\Enums\StatutClient;
use App\Models\ActivityLog;
use App\Models\Client;
use App\Models\User;
use App\Notifications\Client\AccesClient;
use App\Support\CodeAcces;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Cahier M3 : comptes clients créés par le garage, code d'activation, envoi de l'accès. */
class ClientsTest extends TestCase
{
    use RefreshDatabase;

    private User $proprietaire;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutDefer();
        $this->proprietaire = User::factory()->proprietaire()->create();
    }

    private function donnees(array $autres = []): array
    {
        return $autres + [
            'first_name' => 'Julie',
            'last_name' => 'Gagnon',
            'email' => 'Julie.Gagnon@Exemple.test ',
            'phone' => '(514) 555 0199',
            'address_line' => '4521, rue Fabre',
            'city' => 'Montréal',
            'postal_code' => 'h2j3v6',
            'contact_preference' => 'courriel',
            'internal_notes' => 'Stationnement dans la ruelle.',
        ];
    }

    public function test_le_garage_cree_un_client_et_un_code_apparait(): void
    {
        $this->actingAs($this->proprietaire, 'garage');

        $reponse = $this->post(route('garage.clients.store'), $this->donnees());

        $client = Client::sole();
        $reponse->assertRedirect(route('garage.clients.show', $client));
        $this->assertSame(StatutClient::Invite, $client->status);
        $this->assertSame('julie.gagnon@exemple.test', $client->email);
        $this->assertSame('514-555-0199', $client->phone);
        $this->assertSame('H2J 3V6', $client->postal_code);
        $this->assertSame($this->proprietaire->id, $client->created_by_user_id);
        $this->assertMatchesRegularExpression('/^CL-[0-9A-Z]{6}$/', $client->ref);

        // Le code : jamais en clair dans la base, seulement une empreinte et une copie chiffrée
        $code = $client->codeAcces();
        $this->assertMatchesRegularExpression('/^BP-\w{4}-\w{4}$/', $code);
        $this->assertSame(CodeAcces::empreinte(CodeAcces::normaliser($code)), $client->access_code_hash);
        $this->assertStringNotContainsString($code, (string) $client->access_code_encrypted);

        // La fiche affiche le code et l'adresse ne contient que la référence publique
        $this->get(route('garage.clients.show', $client))->assertOk()->assertSee($code)->assertSee('Copier le message');
        $this->assertStringContainsString('/garage/clients/'.$client->ref, route('garage.clients.show', $client));

        $this->assertDatabaseHas('activity_logs', ['action' => ActionJournal::ClientCree->value, 'subject_id' => $client->id, 'user_id' => $this->proprietaire->id]);
    }

    public function test_le_courriel_est_obligatoire_et_unique(): void
    {
        $this->actingAs($this->proprietaire, 'garage');
        Client::factory()->create(['email' => 'pris@exemple.test']);

        $this->post(route('garage.clients.store'), $this->donnees(['email' => '']))->assertSessionHasErrors('email');
        $this->post(route('garage.clients.store'), $this->donnees(['email' => 'PRIS@exemple.test']))
            ->assertSessionHasErrors(['email' => 'Un client a déjà ce courriel. Cherchez-le dans la liste des clients.']);
        $this->post(route('garage.clients.store'), $this->donnees(['postal_code' => '12345']))->assertSessionHasErrors('postal_code');
        $this->post(route('garage.clients.store'), $this->donnees(['phone' => '555-01']))->assertSessionHasErrors('phone');

        $this->assertSame(1, Client::count());
    }

    public function test_regenerer_le_code_rend_l_ancien_inutilisable(): void
    {
        $this->actingAs($this->proprietaire, 'garage');
        $client = Client::factory()->create();
        $ancien = $client->attribuerCodeAcces();

        $this->post(route('garage.clients.code', $client))->assertRedirect(route('garage.clients.show', $client));

        $client->refresh();
        $nouveau = $client->codeAcces();
        $this->assertNotSame($ancien, $nouveau);
        $this->assertNull(Client::parCodeAcces(CodeAcces::normaliser($ancien))->first());
        $this->assertTrue(Client::parCodeAcces(CodeAcces::normaliser($nouveau))->first()->is($client));
    }

    public function test_envoyer_l_acces_par_courriel(): void
    {
        Notification::fake();
        $this->actingAs($this->proprietaire, 'garage');
        $client = Client::factory()->create();
        $code = $client->attribuerCodeAcces();

        $this->post(route('garage.clients.envoyer-acces', $client))->assertSessionHas('statut');

        Notification::assertSentTo($client, AccesClient::class, function (AccesClient $avis) use ($client, $code) {
            $courriel = $avis->toMail($client);
            $texte = implode(' ', $courriel->introLines).' '.implode(' ', $courriel->outroLines);

            return str_contains($texte, $code)
                && $courriel->actionUrl === route('client.activer')
                && ! str_contains($courriel->actionUrl, $code); // jamais le code dans l'adresse
        });
        $this->assertDatabaseHas('activity_logs', ['action' => ActionJournal::ClientAccesEnvoye->value]);
    }

    public function test_un_compte_actif_n_a_plus_de_code_a_envoyer(): void
    {
        Notification::fake();
        $this->actingAs($this->proprietaire, 'garage');
        $client = Client::factory()->actif()->create();

        $this->post(route('garage.clients.envoyer-acces', $client))->assertSessionHas('erreur');
        $this->post(route('garage.clients.code', $client))->assertSessionHas('erreur');
        $this->get(route('garage.clients.fiche-acces', $client))->assertRedirect(route('garage.clients.show', $client));

        Notification::assertNothingSent();
        $this->assertNull($client->fresh()->access_code_hash);
    }

    public function test_la_fiche_imprimable_montre_le_code(): void
    {
        $this->actingAs($this->proprietaire, 'garage');
        $client = Client::factory()->create();
        $code = $client->attribuerCodeAcces();

        $this->get(route('garage.clients.fiche-acces', $client))->assertOk()->assertSee($code)->assertSee(route('client.activer'));
    }

    public function test_modifier_une_fiche_journalise_les_champs_sans_leurs_valeurs(): void
    {
        $this->actingAs($this->proprietaire, 'garage');
        $client = Client::factory()->create(['phone' => '514-555-0100']);

        $this->put(route('garage.clients.update', $client), [
            'first_name' => $client->first_name,
            'last_name' => $client->last_name,
            'email' => $client->email,
            'phone' => '438 555 0177',
            'address_line' => $client->address_line,
            'city' => $client->city,
            'postal_code' => $client->postal_code,
            'contact_preference' => 'telephone',
            'internal_notes' => '',
        ])->assertRedirect(route('garage.clients.show', $client));

        $this->assertSame('438-555-0177', $client->fresh()->phone);
        $entree = ActivityLog::where('action', ActionJournal::ClientModifie->value)->sole();
        $this->assertEqualsCanonicalizing(['téléphone', 'préférence de contact'], $entree->details['champs']);
        $this->assertStringNotContainsString('438', json_encode($entree->details));
    }

    public function test_desactiver_puis_reactiver(): void
    {
        $this->actingAs($this->proprietaire, 'garage');
        $invite = Client::factory()->create();
        $actif = Client::factory()->actif()->create();

        foreach ([$invite, $actif] as $client) {
            $this->post(route('garage.clients.desactiver', $client));
            $this->assertSame(StatutClient::Desactive, $client->fresh()->status);
        }

        $this->post(route('garage.clients.reactiver', $invite));
        $this->post(route('garage.clients.reactiver', $actif));
        $this->assertSame(StatutClient::Invite, $invite->fresh()->status);
        $this->assertSame(StatutClient::Actif, $actif->fresh()->status);
    }

    public function test_recherche_et_filtre(): void
    {
        $this->actingAs($this->proprietaire, 'garage');
        Client::factory()->create(['first_name' => 'Marc', 'last_name' => 'Bélanger', 'phone' => '514-555-0101']);
        Client::factory()->actif()->create(['first_name' => 'Sophie', 'last_name' => 'Roy', 'phone' => '438-555-0102']);

        $this->get(route('garage.clients', ['q' => 'bélanger']))->assertSee('Marc Bélanger')->assertDontSee('Sophie Roy');
        $this->get(route('garage.clients', ['q' => '4385550102']))->assertSee('Sophie Roy')->assertDontSee('Marc Bélanger');
        $this->get(route('garage.clients', ['q' => 'sophie roy']))->assertSee('Sophie Roy');
        $this->get(route('garage.clients', ['statut' => 'invite']))->assertSee('Marc Bélanger')->assertDontSee('Sophie Roy');
        $this->get(route('garage.clients', ['q' => '%']))->assertDontSee('Marc Bélanger');
    }

    public function test_un_employe_sans_le_droit_clients_est_refuse_partout(): void
    {
        $client = Client::factory()->create();
        $this->actingAs(User::factory()->avecDroits([Permission::RendezVous])->create(), 'garage');

        $this->get(route('garage.clients'))->assertForbidden();
        $this->get(route('garage.clients.create'))->assertForbidden();
        $this->post(route('garage.clients.store'), $this->donnees())->assertForbidden();
        $this->get(route('garage.clients.show', $client))->assertForbidden();
        $this->put(route('garage.clients.update', $client), $this->donnees())->assertForbidden();
        $this->post(route('garage.clients.code', $client))->assertForbidden();
        $this->post(route('garage.clients.envoyer-acces', $client))->assertForbidden();
        $this->get(route('garage.clients.fiche-acces', $client))->assertForbidden();
        $this->post(route('garage.clients.desactiver', $client))->assertForbidden();
    }

    public function test_un_employe_avec_le_droit_clients_peut_creer(): void
    {
        $employe = User::factory()->avecDroits([Permission::Clients])->create();
        $this->actingAs($employe, 'garage');

        $this->post(route('garage.clients.store'), $this->donnees())->assertRedirect();
        $this->assertSame($employe->id, Client::sole()->created_by_user_id);
    }

    public function test_l_identifiant_numerique_ne_mene_a_rien(): void
    {
        $this->actingAs($this->proprietaire, 'garage');
        $client = Client::factory()->create();

        $this->get('/garage/clients/'.$client->id)->assertNotFound();
    }

    public function test_les_secrets_et_notes_ne_sont_jamais_serialises(): void
    {
        $client = Client::factory()->create(['internal_notes' => 'Note confidentielle']);
        $client->attribuerCodeAcces();

        $json = $client->fresh()->toJson();
        foreach (['Note confidentielle', 'access_code_hash', 'access_code_encrypted', 'password', 'remember_token'] as $interdit) {
            $this->assertStringNotContainsString($interdit, $json);
        }
    }
}
