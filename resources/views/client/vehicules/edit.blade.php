<x-layouts.client :titre="$vehicule->nom()">
    <div class="space-y-2">
        <a href="{{ route('client.vehicules.show', $vehicule->ref) }}" class="inline-flex min-h-11 items-center gap-2 font-semibold text-marque hover:underline"><x-icone nom="arrow-left" /> {{ $vehicule->nom() }}</a>
        <h1 class="text-3xl font-extrabold">Modifier le véhicule</h1>
    </div>
    <form method="POST" action="{{ route('client.vehicules.update', $vehicule->ref) }}" class="space-y-8" novalidate>
        @csrf
        @method('PUT')
        @include('client._erreurs', ['sac' => $errors->default])
        @include('client.vehicules._formulaire')
        <div class="flex flex-col gap-3 sm:flex-row">
            <x-bouton type="submit"><x-icone nom="check" /> Enregistrer</x-bouton>
            <x-bouton variante="discret" href="{{ route('client.vehicules.show', $vehicule->ref) }}">Annuler</x-bouton>
        </div>
    </form>
    <form method="POST" action="{{ route('client.vehicules.destroy', $vehicule->ref) }}" class="space-y-3 rounded-2xl border border-separateur bg-carte p-6 shadow-douce">
        @csrf
        @method('DELETE')
        <h2 class="text-lg font-bold">Je n'ai plus ce véhicule</h2>
        <p class="text-texte-2">Il disparaît de votre espace ; les rendez-vous passés le gardent. Une erreur ? Le garage peut le récupérer pendant 30 jours.</p>
        <x-bouton type="submit" variante="danger" class="px-4"><x-icone nom="trash-2" /> Retirer ce véhicule</x-bouton>
    </form>
</x-layouts.client>
