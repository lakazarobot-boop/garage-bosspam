<x-layouts.garage :titre="'Modifier — '.$client->nomComplet()">
    <div class="space-y-2">
        <a href="{{ route('garage.clients.show', $client) }}" class="inline-flex min-h-11 items-center gap-2 font-semibold text-marque hover:underline"><x-icone nom="arrow-left" /> {{ $client->nomComplet() }}</a>
        <h1 class="text-3xl font-extrabold">Modifier la fiche</h1>
        @if ($client->estActif())
            <p class="flex items-start gap-2 rounded-xl bg-attente-fond px-4 py-3 text-attente">
                <x-icone nom="circle-alert" class="mt-0.5 shrink-0" />
                <span>Ce client a activé son compte : s'il change de courriel, il se connectera désormais avec le nouveau.</span>
            </p>
        @endif
    </div>

    <form method="POST" action="{{ route('garage.clients.update', $client) }}" class="space-y-8" novalidate>
        @csrf
        @method('PUT')
        @include('garage.clients._formulaire')
        <div class="flex flex-col gap-3 sm:flex-row">
            <x-bouton type="submit"><x-icone nom="circle-check" /> Enregistrer</x-bouton>
            <x-bouton variante="discret" href="{{ route('garage.clients.show', $client) }}">Annuler</x-bouton>
        </div>
    </form>
</x-layouts.garage>
