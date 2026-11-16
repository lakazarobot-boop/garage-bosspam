{{-- Bouton ou lien-bouton aux contrastes mesurés (charte § 3.3) :
     primaire = blanc sur marque (6,96:1) ; secondaire = marque sur blanc (6,96:1) ;
     inverse = marque sur blanc, pour les bandes de couleur marque ; contour-clair = blanc sur marque ;
     danger = rouge erreur sur blanc (désactiver, supprimer).
     ⚠️ Une classe passée de l'extérieur ne remplace pas une classe de base qui la contredit : ajouter une variante. --}}
@props(['variante' => 'primaire', 'href' => null, 'type' => 'button'])
@php
    $classes = 'inline-flex min-h-12 items-center justify-center gap-2 rounded-xl px-6 py-3 text-center text-base font-bold whitespace-nowrap transition-colors '
        .match ($variante) {
            'primaire' => 'bg-marque text-white shadow-douce hover:bg-marque-fonce',
            'secondaire' => 'border-2 border-marque bg-carte text-marque hover:bg-pastille',
            'inverse' => 'bg-carte text-marque shadow-douce hover:bg-pastille',
            'contour-clair' => 'border-2 border-white text-white hover:bg-white/10',
            'discret' => 'text-marque hover:bg-pastille',
            'danger' => 'text-erreur hover:bg-erreur-fond',
        };
@endphp
@if ($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $classes]) }}>{{ $slot }}</a>
@else
    <button type="{{ $type }}" {{ $attributes->merge(['class' => $classes]) }}>{{ $slot }}</button>
@endif
