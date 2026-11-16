{{-- Pastille d'état d'un compte client : texte + icône, jamais la couleur seule. --}}
@props(['statut'])
@php
    [$classes, $icone] = match ($statut) {
        \App\Enums\StatutClient::Actif => ['bg-confirme-fond text-confirme', 'circle-check'],
        \App\Enums\StatutClient::Invite => ['bg-attente-fond text-attente', 'key-round'],
        \App\Enums\StatutClient::Desactive => ['bg-termine-fond text-termine', 'user-x'],
    };
@endphp
<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-sm font-bold whitespace-nowrap '.$classes]) }}>
    <x-icone :nom="$icone" class="size-4" /> {{ $statut->libelle() }}
</span>
