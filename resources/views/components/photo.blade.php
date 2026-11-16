{{-- Photo d'illustration générée avec Kie (D21), en deux tailles WebP.
     Tant qu'une photo manque, un aplat neutre la remplace (jamais de lien cassé). --}}
@props(['nom', 'alt', 'largeur' => 1600, 'hauteur' => 1200, 'tailles' => '100vw', 'prioritaire' => false])
@php
    $grande = "images/accueil/{$nom}-1600.webp";
    $petite = "images/accueil/{$nom}-800.webp";
    $existe = is_file(public_path($grande));
@endphp
@if ($existe)
    <img src="{{ asset($grande) }}"
         srcset="{{ asset($petite) }} 800w, {{ asset($grande) }} 1600w"
         sizes="{{ $tailles }}"
         alt="{{ $alt }}"
         width="{{ $largeur }}" height="{{ $hauteur }}"
         @if ($prioritaire) fetchpriority="high" @else loading="lazy" @endif
         {{ $attributes->merge(['class' => 'h-full w-full object-cover']) }}>
@else
    <div role="img" aria-label="{{ $alt }}" {{ $attributes->merge(['class' => 'flex h-full w-full items-center justify-center bg-section text-marque']) }}>
        <x-icone nom="car" class="size-16" />
    </div>
@endif
