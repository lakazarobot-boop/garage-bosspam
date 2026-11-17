<x-layouts.garage :titre="$service->name">
    <div class="space-y-2">
        <a href="{{ route('garage.services') }}" class="inline-flex min-h-11 items-center gap-2 font-semibold text-marque hover:underline"><x-icone nom="arrow-left" /> Services</a>
        <h1 class="text-3xl font-extrabold">{{ $service->name }}</h1>
        <p class="text-texte-2">Un rendez-vous déjà pris garde le prix et la durée du jour où il a été réservé.</p>
    </div>

    <form method="POST" action="{{ route('garage.services.update', $service) }}" class="space-y-8" novalidate>
        @csrf
        @method('PUT')
        @include('garage.services._formulaire')
        <div class="flex flex-col gap-3 sm:flex-row">
            <x-bouton type="submit"><x-icone nom="check" /> Enregistrer</x-bouton>
            <x-bouton variante="discret" href="{{ route('garage.services') }}">Annuler</x-bouton>
        </div>
    </form>

    <section class="space-y-3 rounded-2xl border border-separateur bg-carte p-6 shadow-douce" aria-labelledby="titre-activation">
        @if ($service->is_active)
            <h2 id="titre-activation" class="text-lg font-bold">Ne plus proposer ce service</h2>
            <p class="text-texte-2">Désactivé, il disparaît du choix des clients. Les rendez-vous déjà pris le gardent, et vous pourrez le réactiver.</p>
            <form method="POST" action="{{ route('garage.services.desactiver', $service) }}">
                @csrf
                <x-bouton type="submit" variante="danger" class="px-4"><x-icone nom="circle-pause" /> Désactiver le service</x-bouton>
            </form>
        @else
            <h2 id="titre-activation" class="text-lg font-bold">Ce service est désactivé</h2>
            <p class="text-texte-2">Il n'est pas proposé aux clients.</p>
            <form method="POST" action="{{ route('garage.services.reactiver', $service) }}">
                @csrf
                <x-bouton type="submit" variante="secondaire" class="px-4"><x-icone nom="circle-play" /> Réactiver le service</x-bouton>
            </form>
        @endif
    </section>
</x-layouts.garage>
