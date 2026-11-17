<x-layouts.client titre="Ajouter un véhicule">
    <div class="space-y-2">
        <a href="{{ route('client.vehicules') }}" class="inline-flex min-h-11 items-center gap-2 font-semibold text-marque hover:underline"><x-icone nom="arrow-left" /> Mes véhicules</a>
        <h1 class="text-3xl font-extrabold">Ajouter un véhicule</h1>
    </div>
    <form method="POST" action="{{ route('client.vehicules.store') }}" class="space-y-8" novalidate>
        @csrf
        @include('client._erreurs', ['sac' => $errors->default])
        @include('client.vehicules._formulaire')
        <div class="flex flex-col gap-3 sm:flex-row">
            <x-bouton type="submit"><x-icone nom="plus" /> Ajouter le véhicule</x-bouton>
            <x-bouton variante="discret" href="{{ route('client.vehicules') }}">Annuler</x-bouton>
        </div>
    </form>
</x-layouts.client>
