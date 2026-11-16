<x-layouts.garage :titre="'Modifier — '.$employe->name">
    <div class="space-y-2">
        <a href="{{ route('garage.employes') }}" class="inline-flex min-h-11 items-center gap-2 font-semibold text-marque hover:underline"><x-icone nom="arrow-left" /> Employés</a>
        <h1 class="text-3xl font-extrabold">{{ $employe->name }}</h1>
        <p class="text-texte-2">Les nouveaux droits s'appliquent dès sa prochaine page.</p>
    </div>
    <form method="POST" action="{{ route('garage.employes.update', $employe) }}" class="space-y-8" novalidate>
        @csrf
        @method('PUT')
        @include('garage.employes._formulaire')
        <div class="flex flex-col gap-3 sm:flex-row">
            <x-bouton type="submit"><x-icone nom="circle-check" /> Enregistrer</x-bouton>
            <x-bouton variante="discret" href="{{ route('garage.employes') }}">Annuler</x-bouton>
        </div>
    </form>
</x-layouts.garage>
