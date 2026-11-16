<x-layouts.public titre="Rejoindre l'équipe">
    <x-carte-formulaire icone="user-plus" titre="Bienvenue dans l'équipe" sous-titre="Choisissez votre mot de passe pour accéder au tableau de bord du garage.">
        <form method="POST" action="{{ route('garage.invitation.accepter') }}" class="space-y-5" novalidate>
            @csrf
            <input type="hidden" name="token" value="{{ $jeton }}">
            <x-champ nom="email" libelle="Votre courriel" type="email" autocomplete="username" required autofocus
                     aide="Celui qui a reçu l'invitation." />
            <x-champ nom="password" libelle="Mot de passe" type="password" autocomplete="new-password" required aide="10 caractères au moins." />
            <x-champ nom="password_confirmation" libelle="Retapez le mot de passe" type="password" autocomplete="new-password" required />
            <x-bouton type="submit" class="w-full"><x-icone nom="log-in" /> Enregistrer et entrer</x-bouton>
        </form>
    </x-carte-formulaire>
</x-layouts.public>
