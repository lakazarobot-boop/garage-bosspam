<x-layouts.garage titre="Inviter un employé">
    <div class="space-y-2">
        <a href="{{ route('garage.employes') }}" class="inline-flex min-h-11 items-center gap-2 font-semibold text-marque hover:underline"><x-icone nom="arrow-left" /> Employés</a>
        <h1 class="text-3xl font-extrabold">Inviter un employé</h1>
        <p class="text-texte-2">Il reçoit un courriel avec un lien pour choisir son mot de passe.</p>
    </div>
    <form method="POST" action="{{ route('garage.employes.store') }}" class="space-y-8" novalidate>
        @csrf
        @include('garage.employes._formulaire')
        <div class="flex flex-col gap-3 sm:flex-row">
            <x-bouton type="submit"><x-icone nom="send" /> Envoyer l'invitation</x-bouton>
            <x-bouton variante="discret" href="{{ route('garage.employes') }}">Annuler</x-bouton>
        </div>
    </form>
</x-layouts.garage>
