@php use App\Support\Format; @endphp
<x-layouts.client titre="Tableau de bord">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div class="space-y-1">
            <h1 class="text-3xl font-extrabold">Bonjour {{ $client->first_name }}</h1>
            <p class="text-texte-2">Votre espace client {{ reglage('garage.nom') }}.</p>
        </div>
        @include('client._prendre-rendez-vous')
    </div>

    @foreach ($propositions as $rdv)
        <a href="{{ route('client.rendez-vous.show', $rdv->ref) }}" class="flex items-start gap-3 rounded-2xl border-2 border-proposition bg-proposition-fond p-5 hover:bg-pastille">
            <x-icone nom="calendar-range" class="mt-0.5 shrink-0 text-proposition" />
            <span><span class="block font-bold text-proposition">Le garage vous propose une autre date</span>
                <span class="block text-texte">pour votre rendez-vous du {{ Format::date($rdv->starts_at) }} ({{ $rdv->service->name }}). Répondez ici.</span></span>
        </a>
    @endforeach

    <section aria-labelledby="titre-prochain" class="space-y-4 rounded-2xl border border-separateur bg-carte p-6 shadow-douce">
        <h2 id="titre-prochain" class="flex items-center gap-2 text-lg font-bold"><x-icone nom="calendar-days" class="text-marque" /> Prochain rendez-vous</h2>
        @if ($prochain)
            <a href="{{ route('client.rendez-vous.show', $prochain->ref) }}" class="block space-y-2 rounded-xl bg-section p-4 hover:bg-pastille">
                <span class="block text-xl font-bold">{{ ucfirst(Format::date($prochain->starts_at)) }}, {{ Format::heureRonde($prochain->starts_at) }}</span>
                <span class="block text-texte-2">{{ $prochain->service->name }}@if ($prochain->vehicle) · {{ $prochain->vehicle->nom() }}@endif</span>
                <x-pastille :etat="$prochain->status" />
            </a>
        @else
            <p class="text-texte-2">Aucun rendez-vous à venir.</p>
        @endif
        @if ($enAttente->count() > ($prochain && $prochain->status->value === 'en_attente' ? 1 : 0))
            <p class="text-texte-2">{{ $enAttente->count() }} rendez-vous attendent la confirmation du garage. <a href="{{ route('client.rendez-vous') }}" class="font-semibold text-marque underline underline-offset-4">Voir mes rendez-vous</a></p>
        @endif
    </section>

    <section aria-labelledby="titre-vehicules" class="space-y-4 rounded-2xl border border-separateur bg-carte p-6 shadow-douce">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 id="titre-vehicules" class="flex items-center gap-2 text-lg font-bold"><x-icone nom="car" class="text-marque" /> Mes véhicules</h2>
            <x-bouton variante="secondaire" href="{{ route('client.vehicules.create') }}" class="px-4"><x-icone nom="plus" /> Ajouter un véhicule</x-bouton>
        </div>
        @if ($vehicules->isEmpty())
            <p class="text-texte-2">Ajoutez votre véhicule : le garage saura quoi apporter, et vous suivrez sa vidange.</p>
        @else
            <ul class="grid gap-3 sm:grid-cols-2">
                @foreach ($vehicules as $vehicule)
                    <li>
                        <a href="{{ route('client.vehicules.show', $vehicule->ref) }}" class="flex flex-col gap-2 rounded-xl border border-separateur p-4 hover:border-marque">
                            <span class="font-bold text-marque">{{ $vehicule->nom() }}</span>
                            <span class="flex flex-wrap items-center gap-2 text-texte-2">Vidange : <x-pastille :etat="$vehicule->etatVidange()" /></span>
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</x-layouts.client>
