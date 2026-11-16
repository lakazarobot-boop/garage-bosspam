<?php

namespace Tests\Feature\Client;

use App\Enums\ActionJournal;
use App\Enums\StatutClient;
use App\Models\Client;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Cahier M4 et modélisation § 4.4 : activation par code, usage unique, essais limités. */
class ActivationTest extends TestCase
{
    use RefreshDatabase;

    private const MOT_DE_PASSE = 'garage-bosspam-2026';

    private function clientAvecCode(array $attributs = []): array
    {
        $client = Client::factory()->create($attributs + ['email' => 'julie@exemple.test']);

        return [$client, $client->attribuerCodeAcces()];
    }

    private function terminer(array $autres = []): TestResponse
    {
        return $this->post(route('client.activer.enregistrer'), $autres + [
            'email' => 'Julie@Exemple.test',
            'password' => self::MOT_DE_PASSE,
            'password_confirmation' => self::MOT_DE_PASSE,
            'consentement' => '1',
        ]);
    }

    public function test_parcours_complet_le_code_ne_fonctionne_plus_ensuite(): void
    {
        [$client, $code] = $this->clientAvecCode();

        $this->post(route('client.activer.code'), ['code' => strtolower(str_replace('-', ' ', $code))])
            ->assertRedirect(route('client.activer.compte'));
        $this->get(route('client.activer.compte'))->assertOk()->assertSee('j•••@e•••.test')->assertDontSee('julie@exemple.test');

        $this->terminer()->assertRedirect(route('client.espace'));

        $client->refresh();
        $this->assertSame(StatutClient::Actif, $client->status);
        $this->assertTrue(Hash::check(self::MOT_DE_PASSE, $client->password));
        $this->assertNull($client->access_code_hash);
        $this->assertNull($client->access_code_encrypted);
        $this->assertNotNull($client->activated_at);
        $this->assertNotNull($client->privacy_consent_at);
        $this->assertSame(config('garage.politique_version'), $client->privacy_policy_version);
        $this->assertAuthenticatedAs($client, 'client');
        $this->assertDatabaseHas('activity_logs', ['action' => ActionJournal::ClientActive->value, 'user_id' => null, 'subject_id' => $client->id]);

        // Le même code, une seconde fois : refusé
        auth('client')->logout();
        $this->post(route('client.activer.code'), ['code' => $code])->assertSessionHasErrors('code');
    }

    public function test_un_code_faux_desactive_ou_regenere_recoit_la_meme_reponse(): void
    {
        [$desactive, $codeDesactive] = $this->clientAvecCode(['email' => 'a@exemple.test']);
        $desactive->forceFill(['status' => StatutClient::Desactive])->save();

        [$regenere, $ancienCode] = $this->clientAvecCode(['email' => 'b@exemple.test']);
        $regenere->attribuerCodeAcces();

        $messages = [];
        foreach (['BP-0000-0000', $codeDesactive, $ancienCode] as $code) {
            $messages[] = $this->post(route('client.activer.code'), ['code' => $code])
                ->assertSessionHasErrors('code')->getSession()->get('errors')->first('code');
        }

        $this->assertCount(1, array_unique($messages));
    }

    public function test_cinq_essais_par_quart_d_heure(): void
    {
        [, $code] = $this->clientAvecCode();

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('client.activer.code'), ['code' => 'BP-0000-000'.$i]);
        }

        // Même le bon code est refusé tant que la limite court
        $this->post(route('client.activer.code'), ['code' => $code])
            ->assertSessionHasErrors(['code'])
            ->assertRedirect();
        $this->assertStringContainsString('Trop d\'essais', session('errors')->first('code'));

        $this->travel(16)->minutes();
        $this->post(route('client.activer.code'), ['code' => $code])->assertRedirect(route('client.activer.compte'));
    }

    public function test_le_courriel_doit_etre_celui_du_dossier(): void
    {
        [$client, $code] = $this->clientAvecCode();
        $this->post(route('client.activer.code'), ['code' => $code]);

        $this->terminer(['email' => 'autre@exemple.test'])->assertSessionHasErrors('email');
        $this->assertSame(StatutClient::Invite, $client->fresh()->status);
    }

    public function test_mot_de_passe_de_dix_caracteres_et_consentement_obligatoires(): void
    {
        [$client, $code] = $this->clientAvecCode();
        $this->post(route('client.activer.code'), ['code' => $code]);

        $this->terminer(['password' => 'court', 'password_confirmation' => 'court'])->assertSessionHasErrors('password');
        $this->terminer(['password_confirmation' => 'different-123'])->assertSessionHasErrors('password');
        $this->terminer(['consentement' => null])->assertSessionHasErrors('consentement');

        $this->assertSame(StatutClient::Invite, $client->fresh()->status);
    }

    public function test_l_etape_deux_exige_un_code_valide_dans_la_session(): void
    {
        $this->get(route('client.activer.compte'))->assertRedirect(route('client.activer'));
        $this->terminer()->assertRedirect(route('client.activer'));

        // Code régénéré par le garage pendant que le client est à l'étape 2 : la session ne vaut plus
        [$client, $code] = $this->clientAvecCode();
        $this->post(route('client.activer.code'), ['code' => $code]);
        $client->attribuerCodeAcces();

        $this->terminer()->assertRedirect(route('client.activer'));
        $this->assertSame(StatutClient::Invite, $client->fresh()->status);
    }

    public function test_l_etape_deux_expire_apres_trente_minutes(): void
    {
        [$client, $code] = $this->clientAvecCode();
        $this->post(route('client.activer.code'), ['code' => $code]);

        $this->travel(31)->minutes();
        $this->terminer()->assertRedirect(route('client.activer'));
        $this->assertSame(StatutClient::Invite, $client->fresh()->status);
    }
}
