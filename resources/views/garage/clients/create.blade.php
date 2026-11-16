<x-layouts.garage titre="Nouveau client">
    <div class="space-y-2">
        <a href="{{ route('garage.clients') }}" class="inline-flex min-h-11 items-center gap-2 font-semibold text-marque hover:underline"><x-icone nom="arrow-left" /> Clients</a>
        <h1 class="text-3xl font-extrabold">Nouveau client</h1>
        <p class="text-texte-2">À l'enregistrement, un code d'activation <strong>BP-XXXX-XXXX</strong> est créé : vous l'envoyez au client par courriel, par texto ou sur papier.</p>
    </div>

    <form method="POST" action="{{ route('garage.clients.store') }}" class="space-y-8" novalidate>
        @csrf
        @include('garage.clients._formulaire')
        <div class="flex flex-col gap-3 sm:flex-row">
            <x-bouton type="submit"><x-icone nom="user-plus" /> Créer la fiche et le code</x-bouton>
            <x-bouton variante="discret" href="{{ route('garage.clients') }}">Annuler</x-bouton>
        </div>
    </form>
</x-layouts.garage>
