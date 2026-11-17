<?php

namespace App\Support;

/**
 * Estimation montrée au récapitulatif d'un rendez-vous (modélisation § 2.3, v1.1) :
 * prix du service (s'il a un montant affiché) + frais de déplacement ; si le garage perçoit les taxes,
 * TPS et TVQ calculées chacune sur ce total et arrondies au cent. Rien n'est encaissé par le site.
 */
final class Estimation
{
    /**
     * @param  ?int  $prixServiceCents  null : pas de montant (sur soumission, ou prix non affiché)
     * @param  ?array{tps: int, tvq: int}  $taux  millièmes de pour cent, ou null si le garage ne perçoit pas les taxes
     */
    public function __construct(
        public readonly ?int $prixServiceCents,
        public readonly int $fraisDeplacementCents,
        public readonly ?array $taux,
    ) {}

    /** Les taux à copier dans un rendez-vous : ceux du moment si les taxes sont activées, sinon null. */
    public static function tauxEnVigueur(): ?array
    {
        return reglage('taxes.actives')
            ? ['tps' => (int) reglage('taxes.tps_taux'), 'tvq' => (int) reglage('taxes.tvq_taux')]
            : null;
    }

    public function sousTotal(): int
    {
        return ($this->prixServiceCents ?? 0) + $this->fraisDeplacementCents;
    }

    public function tps(): ?int
    {
        return $this->taux === null ? null : self::taxe($this->sousTotal(), $this->taux['tps']);
    }

    public function tvq(): ?int
    {
        return $this->taux === null ? null : self::taxe($this->sousTotal(), $this->taux['tvq']);
    }

    public function total(): int
    {
        return $this->sousTotal() + ($this->tps() ?? 0) + ($this->tvq() ?? 0);
    }

    /** Arrondi au cent le plus proche (demi vers le haut), en entiers seulement. */
    public static function taxe(int $baseCents, int $milliemes): int
    {
        return intdiv($baseCents * $milliemes + 50_000, 100_000);
    }
}
