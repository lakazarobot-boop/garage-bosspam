<?php

namespace App\Support;

use App\Enums\ZoneDeplacement;
use Illuminate\Support\Str;

/**
 * Zone et frais de déplacement (D10, modélisation § 4.2).
 *
 * 1. Code postal valide : H1, H2, H3, H4, H5, H8 ou H9 → île de Montréal (gratuit) ; tout autre → hors de l'île
 *    (H7 = Laval). L'Île-Bizard (H9C, H9E), l'Île-des-Sœurs (H3E) et L'Île-Dorval sont dans l'agglomération.
 * 2. Pas de code postal valide : la ville parmi les 16 municipalités de l'agglomération (ou un arrondissement
 *    de Montréal souvent écrit comme ville) → île ; sinon → à confirmer par le garage.
 */
final class Deplacement
{
    private const PREFIXES_ILE = ['H1', 'H2', 'H3', 'H4', 'H5', 'H8', 'H9'];

    private const CODE_POSTAL = '/^[ABCEGHJ-NPRSTVXY]\d[ABCEGHJ-NPRSTV-Z] ?\d[ABCEGHJ-NPRSTV-Z]\d$/';

    /**
     * Les 16 municipalités de l'agglomération de Montréal, puis les arrondissements et quartiers écrits comme ville.
     * Jamais un quartier qui porte aussi le nom d'une municipalité hors de l'île (Mercier, Saint-Michel, Saint-Henri,
     * Ville-Marie) : seulement sa forme composée, sinon la zone reste « à confirmer » (revue Pat, étape 2).
     */
    private const VILLES_ILE = [
        'montreal', 'baie d urfe', 'beaconsfield', 'cote saint luc', 'dollard des ormeaux', 'dorval', 'hampstead',
        'kirkland', 'l ile dorval', 'ile dorval', 'montreal est', 'montreal ouest', 'mont royal', 'pointe claire',
        'sainte anne de bellevue', 'senneville', 'westmount',
        'montreal east', 'montreal west', 'mount royal', 'town of mount royal', 'ville mont royal', 'tmr', 'ddo',
        'ahuntsic', 'ahuntsic cartierville', 'cartierville', 'anjou', 'cote des neiges', 'notre dame de grace', 'ndg',
        'lachine', 'lasalle', 'le plateau mont royal', 'plateau mont royal', 'le sud ouest', 'l ile bizard', 'ile bizard',
        'sainte genevieve', 'hochelaga', 'hochelaga maisonneuve', 'mercier hochelaga maisonneuve',
        'montreal nord', 'outremont', 'pierrefonds', 'pierrefonds roxboro', 'roxboro', 'riviere des prairies',
        'pointe aux trembles', 'rosemont', 'rosemont la petite patrie', 'la petite patrie', 'saint laurent',
        'saint leonard', 'verdun', 'ile des soeurs', 'l ile des soeurs', 'nuns island', 'villeray', 'parc extension',
        'villeray saint michel parc extension', 'griffintown', 'pointe saint charles', 'rosemont petite patrie',
    ];

    public static function zone(?string $codePostal, ?string $ville = null): ZoneDeplacement
    {
        $code = strtoupper(preg_replace('/\s+/', '', (string) $codePostal));

        if ($code !== '' && preg_match(self::CODE_POSTAL, $code)) {
            return in_array(substr($code, 0, 2), self::PREFIXES_ILE, true) ? ZoneDeplacement::Ile : ZoneDeplacement::HorsIle;
        }

        return in_array(self::normaliserVille($ville), self::VILLES_ILE, true) ? ZoneDeplacement::Ile : ZoneDeplacement::AConfirmer;
    }

    /** Frais en cents : 0 sur l'île, le montant réglé par le garage hors de l'île, null s'il faut confirmer la zone. */
    public static function frais(ZoneDeplacement $zone): ?int
    {
        return match ($zone) {
            ZoneDeplacement::Ile => 0,
            ZoneDeplacement::HorsIle => (int) reglage('deplacement.frais_hors_ile_cents'),
            ZoneDeplacement::AConfirmer => null,
        };
    }

    /** Phrase montrée au client et au garage : « Île de Montréal : déplacement gratuit ». */
    public static function phrase(ZoneDeplacement $zone): string
    {
        return match ($zone) {
            ZoneDeplacement::Ile => 'Île de Montréal : déplacement gratuit',
            ZoneDeplacement::HorsIle => 'Hors de l\'île : frais de déplacement de '.Format::montant(self::frais($zone)),
            ZoneDeplacement::AConfirmer => 'Zone à confirmer par le garage (code postal manquant ou incomplet)',
        };
    }

    /** « Ville-Saint-Laurent », « St-Laurent », « VILLE DE MONTRÉAL » → « saint laurent », « montreal ». */
    private static function normaliserVille(?string $ville): string
    {
        $texte = ' '.trim((string) preg_replace('/[^a-z0-9]+/', ' ', strtolower(Str::ascii((string) $ville)))).' ';
        $texte = str_replace([' st ', ' ste '], [' saint ', ' sainte '], $texte);
        $texte = preg_replace('/^ (ville de |ville d |city of |town of (?!mount royal)|arrondissement )/', ' ', $texte);
        $texte = str_replace(' ville saint laurent ', ' saint laurent ', $texte);

        return trim((string) $texte);
    }
}
