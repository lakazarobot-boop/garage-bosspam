<x-etape-reservation etape="vehicule" :en-modification="$enModification">
    @if ($vehicules->isNotEmpty())
        <form method="POST" action="{{ route('client.reservation.enregistrer', 'vehicule') }}" class="space-y-6" novalidate>
            @csrf
            <fieldset class="space-y-3">
                <legend class="text-lg font-bold">Pour quel véhicule ?</legend>
                <div class="grid gap-3 sm:grid-cols-2">
                    @foreach ($vehicules as $vehicule)
                        <label class="flex items-start gap-3 rounded-2xl border border-separateur bg-carte p-5 shadow-douce has-[:checked]:border-marque has-[:checked]:bg-pastille">
                            <input type="radio" name="vehicule" value="{{ $vehicule->ref }}" class="mt-1 size-5 shrink-0 accent-marque"
                                   @checked(old('vehicule', $brouillon['vehicule'] ?? ($vehicules->count() === 1 ? $vehicule->ref : null)) === $vehicule->ref)>
                            <span><span class="block font-bold">{{ $vehicule->nom() }}</span>
                                <span class="block text-texte-2">{{ $vehicule->mileage !== null ? number_format($vehicule->mileage, 0, ',', ' ').' km' : 'Kilométrage à renseigner' }}@if ($vehicule->plate) · {{ $vehicule->plate }}@endif</span></span>
                        </label>
                    @endforeach
                </div>
            </fieldset>
            <div class="flex flex-col gap-3 sm:flex-row">
                <x-bouton type="submit">Continuer <x-icone nom="chevron-right" /></x-bouton>
                <x-bouton variante="discret" href="{{ route('client.reservation.etape', 'service') }}"><x-icone nom="chevron-left" /> Retour</x-bouton>
            </div>
        </form>
    @endif

    <form method="POST" action="{{ route('client.reservation.enregistrer', 'vehicule') }}" class="space-y-5 rounded-2xl border border-separateur bg-carte p-6 shadow-douce" novalidate>
        @csrf
        <input type="hidden" name="action" value="ajouter">
        <h2 class="flex items-center gap-2 text-lg font-bold"><x-icone nom="plus" class="text-marque" /> {{ $vehicules->isEmpty() ? 'Votre véhicule' : 'Un autre véhicule' }}</h2>
        <p class="text-texte-2">L'essentiel suffit ; vous compléterez sa fiche (vidange, pneus, photos) plus tard.</p>
        <div class="grid gap-5 sm:grid-cols-2">
            <x-champ nom="nouveau_make" libelle="Marque" placeholder="Toyota" />
            <x-champ nom="nouveau_model" libelle="Modèle" placeholder="Corolla" />
            <x-champ nom="nouveau_year" libelle="Année" inputmode="numeric" facultatif />
            <x-champ nom="nouveau_mileage" libelle="Kilométrage actuel" inputmode="numeric" />
        </div>
        <x-bouton type="submit" :variante="$vehicules->isEmpty() ? 'primaire' : 'secondaire'"><x-icone nom="plus" /> Ajouter et continuer</x-bouton>
    </form>
</x-etape-reservation>
