<?php

namespace Tests\Unit;

use App\Enums\ZoneDeplacement;
use App\Support\Deplacement;
use App\Support\Estimation;
use App\Support\Format;
use App\Support\Montant;
use App\Support\Taux;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Étape 2 : montants, taux, formats, zone de déplacement (modélisation § 4.2) et estimation (§ 2.3). */
class CalculsEtape2Test extends TestCase
{
    public static function montants(): array
    {
        return [
            ['60', 6000], ['60,5', 6050], ['60,50 $', 6050], ['89,99', 8999], ['1 250,00', 125000],
            ['1250.00', 125000], ['1,250.75', 125075], ['1.250,75', 125075], ['0', 0], [' 75 ', 7500],
            ['abc', null], ['-5', null], ['60,555', null], ['', null], [null, null],
        ];
    }

    #[DataProvider('montants')]
    public function test_un_montant_saisi_devient_des_cents(?string $saisie, ?int $cents): void
    {
        $this->assertSame($cents, Montant::versCents($saisie));
    }

    public function test_un_taux_saisi_devient_des_milliemes(): void
    {
        $this->assertSame(9975, Taux::versMilliemes('9,975'));
        $this->assertSame(9975, Taux::versMilliemes('9.975 %'));
        $this->assertSame(5000, Taux::versMilliemes('5'));
        $this->assertSame(5500, Taux::versMilliemes('5,5'));
        $this->assertNull(Taux::versMilliemes('9,9755'));
        $this->assertNull(Taux::versMilliemes('cinq'));
        $this->assertSame('9,975', Taux::versSaisie(9975));
        $this->assertSame('5', Taux::versSaisie(5000));
        $this->assertSame('5,5', Taux::versSaisie(5500));
    }

    public function test_les_formats_quebecois(): void
    {
        $this->assertSame("60,00\u{00A0}$", Format::montant(6000));
        $this->assertSame("1\u{00A0}250,00\u{00A0}$", Format::montant(125000));
        $this->assertSame('45 min', Format::duree(45));
        $this->assertSame('1 h', Format::duree(60));
        $this->assertSame('1 h 30', Format::duree(90));
        $this->assertSame('2 h 05', Format::duree(125));
        $this->assertSame('8 h', Format::heureCourte('08:00'));
        $this->assertSame('13 h 30', Format::heureCourte('13:30:00'));
        $this->assertSame("9,975\u{00A0}%", Format::taux(9975));
    }

    public static function adresses(): array
    {
        return [
            'Plateau' => ['H2J 3V6', null, ZoneDeplacement::Ile],
            'Ouest-de-l\'Île' => ['h9r 4n3', null, ZoneDeplacement::Ile],
            'Île-Bizard' => ['H9C 2B3', null, ZoneDeplacement::Ile],
            'Île-des-Sœurs' => ['H3E1A1', null, ZoneDeplacement::Ile],
            'Pointe-aux-Trembles' => ['H1B 5K8', null, ZoneDeplacement::Ile],
            'Laval (H7)' => ['H7N 1A1', 'Laval', ZoneDeplacement::HorsIle],
            'Longueuil (J4)' => ['J4K 2T5', 'Longueuil', ZoneDeplacement::HorsIle],
            'code valide prime sur la ville' => ['H7N 1A1', 'Montréal', ZoneDeplacement::HorsIle],
            'ville seule : Montréal' => [null, 'Montréal', ZoneDeplacement::Ile],
            'ville seule : VILLE DE MONTRÉAL' => [null, 'VILLE DE MONTRÉAL', ZoneDeplacement::Ile],
            'ville seule : St-Laurent' => [null, 'St-Laurent', ZoneDeplacement::Ile],
            'ville seule : Ville Saint-Laurent' => [null, 'Ville Saint-Laurent', ZoneDeplacement::Ile],
            'ville seule : Dollard-Des Ormeaux' => [null, 'Dollard-Des Ormeaux', ZoneDeplacement::Ile],
            'ville seule : L\'Île-Dorval' => [null, 'L\'Île-Dorval', ZoneDeplacement::Ile],
            'ville seule : Ste-Anne-de-Bellevue' => [null, 'Ste-Anne-de-Bellevue', ZoneDeplacement::Ile],
            'ville seule : Laval' => [null, 'Laval', ZoneDeplacement::AConfirmer],
            'code incomplet' => ['H2J', 'Brossard', ZoneDeplacement::AConfirmer],
            'rien' => [null, null, ZoneDeplacement::AConfirmer],
        ];
    }

    #[DataProvider('adresses')]
    public function test_la_zone_de_deplacement(?string $codePostal, ?string $ville, ZoneDeplacement $attendue): void
    {
        $this->assertSame($attendue, Deplacement::zone($codePostal, $ville));
    }

    public function test_l_estimation_sans_taxes(): void
    {
        $estimation = new Estimation(10_000, 6_000, null);

        $this->assertSame(16_000, $estimation->sousTotal());
        $this->assertNull($estimation->tps());
        $this->assertNull($estimation->tvq());
        $this->assertSame(16_000, $estimation->total());
    }

    public function test_l_estimation_avec_tps_et_tvq_arrondies_au_cent(): void
    {
        $estimation = new Estimation(10_000, 6_000, ['tps' => 5000, 'tvq' => 9975]);

        $this->assertSame(800, $estimation->tps());   // 160,00 $ × 5 %
        $this->assertSame(1596, $estimation->tvq());  // 160,00 $ × 9,975 % = 15,96 $
        $this->assertSame(18_396, $estimation->total());

        // 89,99 $ × 9,975 % = 8,9765… → 8,98 $ ; × 5 % = 4,4995 → 4,50 $
        $this->assertSame(898, Estimation::taxe(8999, 9975));
        $this->assertSame(450, Estimation::taxe(8999, 5000));
    }

    public function test_l_estimation_sans_montant_de_service(): void
    {
        $estimation = new Estimation(null, 0, ['tps' => 5000, 'tvq' => 9975]);

        $this->assertSame(0, $estimation->total());
    }
}
