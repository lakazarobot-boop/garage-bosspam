<x-layouts.garage titre="Nouveau service">
    <div class="space-y-2">
        <a href="{{ route('garage.services') }}" class="inline-flex min-h-11 items-center gap-2 font-semibold text-marque hover:underline"><x-icone nom="arrow-left" /> Services</a>
        <h1 class="text-3xl font-extrabold">Nouveau service</h1>
        <p class="text-texte-2">Il s'ajoute à la fin de la liste ; vous pourrez le déplacer ensuite.</p>
    </div>

    <form method="POST" action="{{ route('garage.services.store') }}" class="space-y-8" novalidate>
        @csrf
        @include('garage.services._formulaire')
        <div class="flex flex-col gap-3 sm:flex-row">
            <x-bouton type="submit"><x-icone nom="plus" /> Créer le service</x-bouton>
            <x-bouton variante="discret" href="{{ route('garage.services') }}">Annuler</x-bouton>
        </div>
    </form>
</x-layouts.garage>
