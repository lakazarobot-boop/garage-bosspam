<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Throwable;

/**
 * Réglages du garage (cahier M10, modélisation § 2.2) : une seule source, la table `settings`.
 *
 * Seules les valeurs CHANGÉES par le garage sont écrites ; une clé absente vaut sa valeur par défaut.
 * Lecture : une requête par requête HTTP (instance « scoped »), jamais de cache partagé qui pourrait
 * rester périmé. Si la base ne répond pas (page d'erreur 500/503), les valeurs par défaut s'appliquent.
 * Raccourci partout : reglage('garage.telephone').
 */
final class Reglages
{
    /** @var array<string, mixed>|null */
    private ?array $enregistres = null;

    /**
     * Toutes les clés connues et leur valeur par défaut. Les taux de taxes sont en millièmes de pour cent
     * (5000 = 5 %, 9975 = 9,975 %), les montants en cents : aucun nombre à virgule n'est stocké.
     *
     * @return array<string, mixed>
     */
    public static function defauts(): array
    {
        return [
            'garage.nom' => config('garage.nom'),
            'garage.nom_legal' => config('garage.nom_legal'),
            'garage.telephone' => config('garage.telephone'),
            'garage.courriel' => config('garage.courriel'),
            'garage.zone' => config('garage.zone'),
            // LCAP (revue Pat, étape 6, D11) : adresse postale de l'expéditeur, exigée dans un message commercial comme le
            // rappel de vidange. Une case postale suffit. Vide : aucun rappel de vidange ne part.
            'garage.adresse_postale' => null,
            'confidentialite.responsable_nom' => null,
            'confidentialite.responsable_courriel' => null,
            'rdv.delai_modification_heures' => 48,
            'rdv.preavis_minimal_heures' => 24,
            'rdv.horizon_jours' => 60,
            'rdv.pas_minutes' => 30,
            'rdv.plafond_a_venir' => 3,
            'rappels.heure_veille' => '17:00',
            'deplacement.frais_hors_ile_cents' => 6000,
            'taxes.actives' => false,
            'taxes.tps_taux' => 5000,
            'taxes.tvq_taux' => 9975,
            'taxes.tps_numero' => null,
            'taxes.tvq_numero' => null,
            'heures.confirmees_le' => null,
        ];
    }

    public function get(string $cle): mixed
    {
        if ($cle === 'garage.telephone_lien') {
            return Format::lienTelephone((string) $this->get('garage.telephone'));
        }

        $defauts = self::defauts();

        if (! array_key_exists($cle, $defauts)) {
            throw new InvalidArgumentException("Réglage inconnu : {$cle}");
        }

        $enregistres = $this->charger();

        return array_key_exists($cle, $enregistres) ? $enregistres[$cle] : $defauts[$cle];
    }

    /** @return array<string, mixed> */
    public function tous(): array
    {
        $defauts = self::defauts();

        return array_merge($defauts, array_intersect_key($this->charger(), $defauts));
    }

    /**
     * Enregistre les valeurs et rend celles qui ont réellement changé : [clé => [avant, après]].
     * Les types comptent (48 ≠ « 48 ») : la requête de formulaire convertit avant d'appeler.
     *
     * @param  array<string, mixed>  $valeurs
     * @return array<string, array{0: mixed, 1: mixed}>
     */
    public function enregistrer(array $valeurs): array
    {
        $avant = $this->tous();
        $changees = [];

        foreach ($valeurs as $cle => $valeur) {
            if (! array_key_exists($cle, $avant)) {
                throw new InvalidArgumentException("Réglage inconnu : {$cle}");
            }

            if ($avant[$cle] !== $valeur) {
                $changees[$cle] = [$avant[$cle], $valeur];
            }
        }

        if ($changees === []) {
            return [];
        }

        $maintenant = now();
        DB::table('settings')->upsert(
            array_map(fn (string $cle) => [
                'key' => $cle,
                'value' => json_encode($changees[$cle][1], JSON_UNESCAPED_UNICODE),
                'updated_at' => $maintenant,
            ], array_keys($changees)),
            ['key'],
            ['value', 'updated_at'],
        );

        $this->enregistres = null;

        return $changees;
    }

    /** À appeler si la table a été écrite autrement que par enregistrer() (tests). */
    public function oublier(): void
    {
        $this->enregistres = null;
    }

    /** @return array<string, mixed> */
    private function charger(): array
    {
        if ($this->enregistres !== null) {
            return $this->enregistres;
        }

        try {
            return $this->enregistres = DB::table('settings')->pluck('value', 'key')
                ->map(fn ($valeur) => json_decode((string) $valeur, true))
                ->all();
        } catch (Throwable) {
            // Base injoignable ou table pas encore créée : valeurs par défaut pour cette requête.
            return $this->enregistres = [];
        }
    }
}
