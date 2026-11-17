@props(['etape', 'enModification' => false])
{{-- Cadre commun des étapes : titre, fil d'étapes (numéro + nom, l'étape en cours annoncée), contenu. --}}
@php
    $noms = ['service' => 'Service', 'vehicule' => 'Véhicule', 'adresse' => 'Adresse', 'date' => 'Date et heure', 'recapitulatif' => 'Récapitulatif'];
    $rang = array_search($etape, array_keys($noms), true);
@endphp
<x-layouts.client :titre="($enModification ? 'Modifier mon rendez-vous' : 'Prendre rendez-vous').' — '.$noms[$etape]">
    <div class="space-y-3">
        <h1 class="text-3xl font-extrabold">{{ $enModification ? 'Modifier mon rendez-vous' : 'Prendre rendez-vous' }}</h1>
        <ol class="flex flex-wrap gap-2" aria-label="Étapes">
            @foreach (array_values($noms) as $i => $nom)
                <li @if ($i === $rang) aria-current="step" @endif
                    class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-sm font-bold {{ $i === $rang ? 'bg-marque text-white' : ($i < $rang ? 'bg-pastille text-marque' : 'bg-section text-texte-2') }}">
                    <span>{{ $i + 1 }}.</span> {{ $nom }}
                </li>
            @endforeach
        </ol>
    </div>
    @include('client._erreurs', ['sac' => $errors->default])
    {{ $slot }}
</x-layouts.client>
