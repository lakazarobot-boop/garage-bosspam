{{-- Logo du garage, dessin et couleurs inchangés (D13). Sur les fonds clairs (menus, pages, fiche imprimable) : sa
     version DÉTOURÉE, fond noir rendu transparent (2026-11-18, D31) — plus de cadre noir posé sur le blanc, et le bleu
     du site est celui du logo (#0450bc). L'original à fond noir reste pour les fonds sombres (pied de page).
     Sans cadre, la taille donnée est celle du logo lui-même. --}}
@props(['taille' => 'h-12'])
<span {{ $attributes->merge(['class' => 'inline-flex shrink-0 items-center']) }}>
    <img src="{{ asset('images/logo-bosspam-detoure.webp') }}" alt="Boss PAM inc. — Électricité, mécanique générale" class="{{ $taille }} w-auto max-w-none" width="538" height="226">
</span>
