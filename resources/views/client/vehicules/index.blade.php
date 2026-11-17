<x-layouts.client titre="Mes véhicules">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div class="space-y-1">
            <h1 class="text-3xl font-extrabold">Mes véhicules</h1>
            <p class="text-texte-2">Leur entretien d'un coup d'œil : vidange, pneus, photos et notes.</p>
        </div>
        <x-bouton href="{{ route('client.vehicules.create') }}"><x-icone nom="plus" /> Ajouter un véhicule</x-bouton>
    </div>
    @if ($vehicules->isEmpty())
        <p class="rounded-2xl border border-dashed border-bordure-champ bg-carte p-8 text-center text-texte-2">Aucun véhicule pour l'instant.</p>
    @else
        <ul class="grid gap-4 sm:grid-cols-2">
            @foreach ($vehicules as $vehicule)
                <li>
                    <a href="{{ route('client.vehicules.show', $vehicule->ref) }}" class="flex h-full flex-col gap-3 rounded-2xl border border-separateur bg-carte p-5 shadow-douce hover:border-marque">
                        <span class="text-lg font-bold text-marque">{{ $vehicule->nom() }}</span>
                        <span class="text-texte-2">{{ $vehicule->mileage !== null ? number_format($vehicule->mileage, 0, ',', ' ').' km' : 'Kilométrage à renseigner' }}@if ($vehicule->plate) · {{ $vehicule->plate }}@endif</span>
                        <span class="flex flex-wrap items-center gap-2 text-texte-2">Vidange : <x-pastille :etat="$vehicule->etatVidange()" /></span>
                    </a>
                </li>
            @endforeach
        </ul>
    @endif
</x-layouts.client>
