<?php

namespace Tests\Feature\Client;

use App\Enums\ActionJournal;
use App\Enums\EtatVidange;
use App\Enums\Permission;
use App\Models\ActivityLog;
use App\Models\Appointment;
use App\Models\Attachment;
use App\Models\Client;
use App\Models\User;
use App\Models\Vehicle;
use App\Notifications\Client\CourrielRemplace;
use App\Support\PiecesJointes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Cahier M5 : mes véhicules (vidange, pneus, photos), mon profil ; isolement des clients (critère 9). */
class VehiculesEtProfilTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutDefer();
        Storage::fake('local');
        $this->travelTo(Carbon::parse('2026-11-16 09:00'));
        $this->client = Client::factory()->actif()->create(['email' => 'julie@exemple.test', 'password' => Hash::make('mot-de-passe-solide')]);
    }

    private function vehicule(array $autres = []): array
    {
        return $autres + [
            'make' => 'Toyota', 'model' => 'Corolla', 'year' => '2018', 'mileage' => '84 500', 'plate' => 'abc 123', 'vin' => '',
            'oil_last_change_date' => '2026-08-01', 'oil_last_change_km' => '80000', 'oil_interval_choix' => '8000', 'oil_interval_months' => '6',
            'oil_reminders_enabled' => '1', 'tire_size' => '225 65 17', 'tire_season' => 'hiver', 'tires_on_rims' => '1', 'notes' => 'Bruit à froid.',
        ];
    }

    public function test_le_client_ajoute_un_vehicule_complet(): void
    {
        $this->actingAs($this->client, 'client')
            ->post(route('client.vehicules.store'), $this->vehicule())
            ->assertSessionHasNoErrors();

        $vehicule = Vehicle::sole();
        $this->assertSame($this->client->id, $vehicule->client_id);
        $this->assertSame(84_500, $vehicule->mileage);
        $this->assertSame('ABC 123', $vehicule->plate);
        $this->assertSame('225/65R17', $vehicule->tire_size);
        $this->assertTrue($vehicule->oil_reminders_enabled);
        $this->assertMatchesRegularExpression('/^VH-[0-9A-Z]{6}$/', $vehicule->ref);
        // 80 000 + 8 000 = 88 000 km (3 500 restants) ; 1er août + 6 mois = 1er février : à jour.
        $this->assertSame(EtatVidange::AJour, $vehicule->etatVidange());

        $this->get(route('client.vehicules.show', $vehicule->ref))->assertOk()->assertSee('À jour')->assertSee('88 000 km');
    }

    public function test_les_regles_de_juin_sur_le_vehicule(): void
    {
        $this->actingAs($this->client, 'client');

        $this->post(route('client.vehicules.store'), $this->vehicule(['mileage' => '']))->assertSessionHasErrors('mileage');
        $this->post(route('client.vehicules.store'), $this->vehicule(['year' => '1899']))->assertSessionHasErrors('year');
        $this->post(route('client.vehicules.store'), $this->vehicule(['oil_last_change_km' => '90000']))->assertSessionHasErrors('oil_last_change_km');
        $this->post(route('client.vehicules.store'), $this->vehicule(['vin' => 'ABC']))->assertSessionHasErrors('vin');
        $this->post(route('client.vehicules.store'), $this->vehicule(['tire_size' => 'gros']))->assertSessionHasErrors('tire_size');
        $this->post(route('client.vehicules.store'), $this->vehicule(['oil_last_change_date' => '2026-12-01']))->assertSessionHasErrors('oil_last_change_date');
        $this->post(route('client.vehicules.store'), $this->vehicule(['year' => '', 'plate' => '', 'oil_interval_choix' => 'libre', 'oil_interval_libre' => '6 500']))
            ->assertSessionHasNoErrors();

        $this->assertSame(6500, Vehicle::sole()->oil_interval_km);
        $this->assertNull(Vehicle::sole()->year);
    }

    public function test_etat_de_la_vidange(): void
    {
        $v = fn (array $a) => Vehicle::factory()->make($a + ['oil_interval_km' => 8000, 'oil_interval_months' => 6]);

        $this->assertSame(EtatVidange::ARenseigner, $v(['mileage' => 50_000])->etatVidange());
        $this->assertSame(EtatVidange::Requis, $v(['mileage' => 88_000, 'oil_last_change_km' => 80_000])->etatVidange());
        $this->assertSame(EtatVidange::BientotDu, $v(['mileage' => 87_200, 'oil_last_change_km' => 80_000])->etatVidange());
        $this->assertSame(EtatVidange::BientotDu, $v(['mileage' => 81_000, 'oil_last_change_km' => 80_000, 'oil_last_change_date' => '2026-06-01'])->etatVidange()); // 1er déc. : moins de 30 jours
        $this->assertSame(EtatVidange::Requis, $v(['mileage' => 81_000, 'oil_last_change_date' => '2026-05-01'])->etatVidange());
    }

    /** Critère 9 : un client ne voit jamais les données d'un autre, même en changeant l'adresse. */
    public function test_un_client_n_atteint_jamais_le_vehicule_d_un_autre(): void
    {
        $autre = Vehicle::factory()->create();
        $photo = $this->photoSur($autre);
        $this->actingAs($this->client, 'client');

        $this->get(route('client.vehicules.show', $autre->ref))->assertNotFound();
        $this->get(route('client.vehicules.edit', $autre->ref))->assertNotFound();
        $this->put(route('client.vehicules.update', $autre->ref), $this->vehicule())->assertNotFound();
        $this->delete(route('client.vehicules.destroy', $autre->ref))->assertNotFound();
        $this->post(route('client.vehicules.photos', $autre->ref), ['photos' => [UploadedFile::fake()->image('a.jpg')]])->assertNotFound();
        $this->delete(route('client.vehicules.photos.destroy', [$autre->ref, $photo->ref]))->assertNotFound();
        $this->get(route('client.photo', $photo->ref))->assertNotFound();
        $this->get(route('client.vehicules'))->assertDontSee($autre->ref);

        $this->assertNotSoftDeleted($autre);
        $this->assertNotSoftDeleted($photo);
    }

    public function test_photos_du_vehicule_iphone_comprises(): void
    {
        $vehicule = Vehicle::factory()->for($this->client)->create();
        $this->actingAs($this->client, 'client');

        // De VRAIS fichiers : UploadedFile::fake() devine le type d'après le NOM, et ferait passer n'importe quoi
        // (revue Pat, D7). Ici, finfo lit le contenu, comme en vrai.
        $heic = $this->vraiFichier('IMG_0001.HEIC', $this->entete('heic'));
        $this->post(route('client.vehicules.photos', $vehicule->ref), ['photos' => [UploadedFile::fake()->image('voyant.jpg'), $heic]])
            ->assertSessionHasNoErrors();

        $this->assertSame(2, $vehicule->photos()->count());
        $this->assertSame('image/heic', $vehicule->photos()->where('mime', '!=', 'image/jpeg')->sole()->mime);

        foreach ([['IMG_0002.HEIC', '<html><script>alert(1)</script></html>'], ['voyant.jpg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'], ['photo.php', '<?php echo 1;']] as [$nom, $contenu]) {
            $this->post(route('client.vehicules.photos', $vehicule->ref), ['photos' => [$this->vraiFichier($nom, $contenu)]])
                ->assertSessionHasErrors('photos.0', null, 'photos');
        }
        $this->assertSame(2, $vehicule->photos()->count());
        $jpeg = $vehicule->photos()->where('mime', 'image/jpeg')->sole();
        Storage::disk('local')->assertExists($jpeg->path);
        $this->assertStringStartsWith('pieces-jointes/vehicule/PJ-', $jpeg->path);
        $this->get(route('client.photo', $jpeg->ref))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->post(route('client.vehicules.photos', $vehicule->ref), ['photos' => [UploadedFile::fake()->create('facture.pdf', 10, 'application/pdf')]])
            ->assertSessionHasErrors('photos.0', null, 'photos');

        $this->delete(route('client.vehicules.photos.destroy', [$vehicule->ref, $jpeg->ref]))->assertRedirect();
        $this->assertSoftDeleted($jpeg);
        $this->get(route('client.photo', $jpeg->ref))->assertNotFound();
    }

    public function test_le_garage_voit_les_photos_selon_ses_droits(): void
    {
        $photo = $this->photoSur(Vehicle::factory()->for($this->client)->create());

        $this->actingAs(User::factory()->avecDroits([Permission::Clients])->create(), 'garage')->get(route('garage.photo', $photo->ref))->assertOk();
        $this->actingAs(User::factory()->avecDroits([Permission::Services])->create(), 'garage')->get(route('garage.photo', $photo->ref))->assertForbidden();
    }

    public function test_retirer_un_vehicule_le_met_a_la_corbeille_et_garde_l_historique(): void
    {
        $vehicule = Vehicle::factory()->for($this->client)->create();
        $rdv = Appointment::factory()->for($this->client)->create(['vehicle_id' => $vehicule->id, 'starts_at' => now()->subMonth(), 'ends_at' => now()->subMonth()->addHour(), 'status' => 'termine']);

        $this->actingAs($this->client, 'client')->delete(route('client.vehicules.destroy', $vehicule->ref))->assertRedirect(route('client.vehicules'));

        $this->assertSoftDeleted($vehicule);
        $this->assertSame($vehicule->id, $rdv->fresh()->vehicle->id);
    }

    public function test_le_profil_ne_touche_ni_au_statut_ni_aux_notes_internes(): void
    {
        $this->client->forceFill(['internal_notes' => 'Client difficile.'])->save();

        $this->actingAs($this->client, 'client')->put(route('client.profil.update'), [
            'first_name' => 'Julie', 'last_name' => 'Gagnon', 'phone' => '(514) 555 0177', 'address_line' => '4521, rue Fabre',
            'city' => 'Montréal', 'postal_code' => 'h2j3v6', 'contact_preference' => 'telephone',
            'status' => 'desactive', 'internal_notes' => 'effacé', 'email' => 'pirate@exemple.test',
        ])->assertSessionHasNoErrors();

        $client = $this->client->fresh();
        $this->assertSame('514-555-0177', $client->phone);
        $this->assertSame('H2J 3V6', $client->postal_code);
        $this->assertSame('actif', $client->status->value);
        $this->assertSame('Client difficile.', $client->internal_notes);
        $this->assertSame('julie@exemple.test', $client->email);
        $this->actingAs($client, 'client')->get(route('client.profil'))->assertDontSee('Client difficile');
    }

    /** Décision du créateur : changer son courriel exige le mot de passe, et l'ancienne adresse est avertie. */
    public function test_changer_son_courriel(): void
    {
        Notification::fake();
        $this->actingAs($this->client, 'client');

        $this->put(route('client.profil.courriel'), ['email' => 'julie.neuf@exemple.test', 'mot_de_passe_courriel' => 'mauvais'])
            ->assertSessionHasErrors('mot_de_passe_courriel', null, 'courriel');
        $this->assertSame('julie@exemple.test', $this->client->fresh()->email);

        $this->put(route('client.profil.courriel'), ['email' => 'Julie.Neuf@Exemple.test', 'mot_de_passe_courriel' => 'mot-de-passe-solide'])
            ->assertSessionHasNoErrors('courriel');

        $this->assertSame('julie.neuf@exemple.test', $this->client->fresh()->email);
        Notification::assertSentOnDemand(CourrielRemplace::class, fn ($n, $c, $destinataire) => $destinataire->routes['mail'] === 'julie@exemple.test');
        $this->assertSame(1, ActivityLog::query()->where('action', ActionJournal::ClientCourrielModifie)->whereNull('user_id')->count());
    }

    public function test_changer_son_mot_de_passe(): void
    {
        $this->actingAs($this->client, 'client');

        $this->put(route('client.profil.mot-de-passe'), ['mot_de_passe_actuel' => 'mot-de-passe-solide', 'password' => 'court', 'password_confirmation' => 'court'])
            ->assertSessionHasErrors('password', null, 'motDePasse');
        $this->put(route('client.profil.mot-de-passe'), ['mot_de_passe_actuel' => 'mot-de-passe-solide', 'password' => 'nouveau-mot-solide', 'password_confirmation' => 'nouveau-mot-solide'])
            ->assertSessionHasNoErrors('motDePasse');

        $this->assertTrue(Hash::check('nouveau-mot-solide', $this->client->fresh()->password));
        $this->get(route('client.profil'))->assertOk(); // cette session-ci reste ouverte
    }

    private function photoSur(Vehicle $vehicule): Attachment
    {
        return PiecesJointes::enregistrer(UploadedFile::fake()->image('photo.jpg'), $vehicule);
    }

    private function vraiFichier(string $nom, string $contenu): UploadedFile
    {
        $chemin = tempnam(sys_get_temp_dir(), 'pj');
        file_put_contents($chemin, $contenu);

        return new UploadedFile($chemin, $nom, null, null, true);
    }

    /** En-tête minimal d'un fichier HEIC (boîte « ftyp » + marque « heic ») : assez pour que finfo le reconnaisse. */
    private function entete(string $marque): string
    {
        return "\x00\x00\x00\x18ftyp".$marque."\x00\x00\x00\x00mif1".$marque.str_repeat("\x00", 64);
    }
}
