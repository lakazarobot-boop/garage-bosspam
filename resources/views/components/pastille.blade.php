{{-- Pastille d'état : [fond, texte, icône] d'un enum (pastille()) et son libellé. Jamais la couleur seule. --}}
@props(['etat'])
@php([$fond, $texte, $icone] = $etat->pastille())
<span {{ $attributes->merge(['class' => "inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-sm font-bold whitespace-nowrap $fond $texte"]) }}>
    <x-icone :nom="$icone" class="size-4" /> {{ $etat->libelle() }}
</span>
