{{-- Logo du garage, même dessin partout (D13), toujours SANS fond (fond noir d'origine rendu transparent, D31) :
     - fond="clair" (par défaut : menus, pages, fiche imprimable) : le bleu exact du logo, #0450bc ;
     - fond="sombre" (pied de page) : le même bleu éclairci, #5b93f5 (5,4:1 sur --sombre ; le bleu exact n'y ferait
       que 2,3:1).
     L'image d'origine à fond noir (images/logo-bosspam.webp) n'est plus affichée : elle sert de source aux deux
     versions. Sans cadre, la taille donnée est celle du logo lui-même. --}}
@props(['taille' => 'h-12', 'fond' => 'clair'])
<span {{ $attributes->merge(['class' => 'inline-flex shrink-0 items-center']) }}>
    <img src="{{ asset($fond === 'sombre' ? 'images/logo-bosspam-sombre.webp' : 'images/logo-bosspam-detoure.webp') }}" alt="Boss PAM inc. — Électricité, mécanique générale" class="{{ $taille }} w-auto max-w-none" width="538" height="226">
</span>
