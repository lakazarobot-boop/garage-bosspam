<?php

namespace Tests\Feature;

use App\Enums\StatutRendezVous;
use App\Models\Appointment;
use App\Models\AppointmentProposal;
use App\Models\BlockedPeriod;
use App\Models\Service;
use App\Support\CalculCreneaux;
use App\Support\HeuresOuverture;
use App\Support\Reglages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Modélisation § 4.1 : créneaux libres. Heures de départ : mardi au samedi 8 h-18 h, lundi et dimanche fermés ;
 * préavis 24 h, horizon 60 jours, pas de 30 min. Lundi 16 novembre 2026, 9 h.
 */
class CalculCreneauxTest extends TestCase
{
    use RefreshDatabase;

    private Service $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-11-16 09:00'));
        $this->service = Service::factory()->create(['duration_minutes' => 60, 'buffer_minutes' => 30]);
    }

    /** @return list<string> heures libres « 08:00 » d'un jour */
    private function heures(string $jour, ?Service $service = null, ?Appointment $exclu = null): array
    {
        return array_map(fn ($c) => $c->format('H:i'), CalculCreneaux::pourService($service ?? $this->service, $exclu, Carbon::parse($jour))[$jour]);
    }

    public function test_un_jour_ouvert_libre(): void
    {
        $this->assertSame(
            ['08:00', '08:30', '09:00', '09:30', '10:00', '10:30', '11:00', '11:30', '12:00', '12:30', '13:00', '13:30', '14:00', '14:30', '15:00', '15:30', '16:00', '16:30', '17:00'],
            $this->heures('2026-11-18'), // mercredi : la dernière heure finit à 18 h pile
        );
    }

    public function test_jours_fermes_preavis_et_horizon(): void
    {
        $this->assertSame([], $this->heures('2026-11-23')); // lundi
        $this->assertSame([], $this->heures('2026-11-22')); // dimanche
        $this->assertSame(['09:00', '09:30'], array_slice($this->heures('2026-11-17'), 0, 2)); // demain : pas avant 9 h (24 h)
        $this->assertNotSame([], $this->heures('2027-01-15')); // vendredi, dernier jour de l'horizon (60 jours)
        $this->assertSame([], $this->heures('2027-01-16')); // au-delà
        $this->assertSame([], $this->heures('2026-11-10')); // passé

        $tous = CalculCreneaux::pourService($this->service);
        $this->assertCount(61, $tous);
        $this->assertSame([], $tous['2026-11-16']);
    }

    public function test_un_rendez_vous_bloque_son_temps_et_sa_route(): void
    {
        Appointment::factory()->a('2026-11-18 10:00', 60, 30)->create(); // occupe 10 h-11 h 30

        $heures = $this->heures('2026-11-18');
        // un candidat de 1 h + 30 min de route qui commence à 8 h 30 finit à 10 h : il passe ; à 9 h, il chevauche.
        $this->assertContains('08:30', $heures);
        $this->assertNotContains('09:00', $heures);
        $this->assertNotContains('10:30', $heures);
        $this->assertNotContains('11:00', $heures);
        $this->assertContains('11:30', $heures);
    }

    public function test_seuls_les_statuts_qui_retiennent_bloquent(): void
    {
        foreach ([StatutRendezVous::Annule, StatutRendezVous::Refuse, StatutRendezVous::Termine, StatutRendezVous::Absent] as $statut) {
            Appointment::factory()->a('2026-11-18 10:00')->create(['status' => $statut]);
        }
        $this->assertContains('10:00', $this->heures('2026-11-18'));

        Appointment::factory()->a('2026-11-18 10:00')->create(['status' => StatutRendezVous::EnAttente]);
        $this->assertNotContains('10:00', $this->heures('2026-11-18'));
    }

    public function test_une_proposition_en_attente_retient_aussi_son_creneau(): void
    {
        $rdv = Appointment::factory()->a('2026-11-19 08:00')->create(['status' => StatutRendezVous::Proposition]);
        AppointmentProposal::query()->create(['appointment_id' => $rdv->id, 'starts_at' => '2026-11-18 14:00', 'ends_at' => '2026-11-18 15:00', 'status' => 'en_attente']);

        $this->assertNotContains('14:00', $this->heures('2026-11-18'));
        $this->assertNotContains('08:00', $this->heures('2026-11-19'));
    }

    public function test_les_periodes_bloquees(): void
    {
        BlockedPeriod::create(['starts_at' => '2026-11-20 00:00', 'ends_at' => '2026-11-21 00:00', 'reason' => 'Vacances']);
        BlockedPeriod::create(['starts_at' => '2026-11-18 13:00', 'ends_at' => '2026-11-18 17:00', 'reason' => 'Journée chargée']);

        $this->assertSame([], $this->heures('2026-11-20'));
        $mercredi = $this->heures('2026-11-18');
        $this->assertContains('11:30', $mercredi); // 11 h 30 + 1 h 30 = 13 h : touche sans chevaucher
        $this->assertNotContains('12:00', $mercredi);
        $this->assertNotContains('16:30', $mercredi);
        $this->assertContains('17:00', $mercredi);
    }

    public function test_un_service_suspendu_reprend_le_lendemain(): void
    {
        $pneus = Service::factory()->create(['suspended_until' => '2026-11-20']);

        $this->assertSame([], $this->heures('2026-11-20', $pneus));
        $this->assertNotSame([], $this->heures('2026-11-21', $pneus));
    }

    public function test_le_pas_et_le_preavis_suivent_les_reglages(): void
    {
        app(Reglages::class)->enregistrer(['rdv.pas_minutes' => 60, 'rdv.preavis_minimal_heures' => 0]);

        $this->assertSame(['10:00', '11:00'], array_slice($this->heures('2026-11-17', null), 2, 2));
        $this->assertSame([], $this->heures('2026-11-16')); // lundi
    }

    public function test_le_rendez_vous_modifie_ne_se_bloque_pas_lui_meme(): void
    {
        $rdv = Appointment::factory()->a('2026-11-18 10:00')->create();

        $this->assertNotContains('10:00', $this->heures('2026-11-18'));
        $this->assertContains('10:00', $this->heures('2026-11-18', null, $rdv));
        $this->assertTrue(CalculCreneaux::estLibre($this->service, Carbon::parse('2026-11-18 10:00'), $rdv));
        $this->assertFalse(CalculCreneaux::estLibre($this->service, Carbon::parse('2026-11-18 10:15'), $rdv)); // hors du pas
    }

    public function test_pause_du_diner(): void
    {
        HeuresOuverture::enregistrer([3 => [['08:00', '12:00'], ['13:00', '18:00']]] + array_fill_keys([1, 2, 4, 5, 6, 7], []));

        $heures = $this->heures('2026-11-18');
        $this->assertContains('11:00', $heures);    // finit à 12 h : le travail tient avant la pause
        $this->assertNotContains('11:30', $heures);
        $this->assertContains('13:00', $heures);
    }
}
