<x-layouts.garage titre="Nouveau rendez-vous">
    <div class="space-y-2">
        <a href="{{ route('garage.rendez-vous') }}" class="inline-flex min-h-11 items-center gap-2 font-semibold text-marque hover:underline"><x-icone nom="arrow-left" /> Rendez-vous</a>
        <h1 class="text-3xl font-extrabold">Nouveau rendez-vous</h1>
        <p class="text-texte-2">Pour quel client ? Un nouveau client se crée d'abord dans « Clients ».</p>
        @if ($prerempli !== [])
            <p class="flex items-center gap-2 font-semibold"><x-icone nom="calendar-days" class="text-marque" /> {{ ucfirst(\App\Support\Format::date(\Illuminate\Support\Carbon::parse($prerempli['date'] ?? today()->toDateString()))) }}{{ isset($prerempli['heure']) ? ', '.\App\Support\Format::heureCourte($prerempli['heure']) : '' }}</p>
        @endif
    </div>

    <form method="GET" action="{{ route('garage.rendez-vous.create') }}" class="grid gap-3 rounded-2xl border border-separateur bg-carte p-4 shadow-douce sm:grid-cols-[1fr_auto] sm:items-end" role="search">
        @foreach ($prerempli as $cle => $valeur)<input type="hidden" name="{{ $cle }}" value="{{ $valeur }}">@endforeach
        <x-champ nom="q" libelle="Chercher le client" type="search" :valeur="$recherche" aide="Nom, téléphone, courriel ou plaque" />
        <x-bouton type="submit" variante="secondaire" class="px-4"><x-icone nom="search" /> Chercher</x-bouton>
    </form>

    @if ($clients->isEmpty())
        <p class="rounded-2xl border border-dashed border-bordure-champ bg-carte p-8 text-center text-texte-2">Aucun client ne correspond.</p>
    @else
        <ul class="divide-y divide-separateur overflow-hidden rounded-2xl border border-separateur bg-carte shadow-douce">
            @foreach ($clients as $client)
                <li><a href="{{ route('garage.rendez-vous.create', ['client' => $client->ref] + $prerempli) }}" class="flex flex-col gap-1 px-5 py-4 hover:bg-section sm:flex-row sm:items-center sm:justify-between">
                    <span><span class="block font-bold text-marque">{{ $client->nomComplet() }} <span class="font-normal text-texte-3">· {{ $client->ref }}</span></span>
                        <span class="block text-texte-2">{{ $client->phone ?: 'sans téléphone' }}@if ($client->city) · {{ $client->city }}@endif</span></span>
                    <span class="inline-flex items-center gap-1 font-semibold text-marque">Choisir <x-icone nom="chevron-right" class="size-4" /></span>
                </a></li>
            @endforeach
        </ul>
        {{ $clients->links() }}
    @endif
</x-layouts.garage>
