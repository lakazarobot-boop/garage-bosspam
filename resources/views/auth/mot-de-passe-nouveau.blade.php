<x-layouts.public titre="Nouveau mot de passe">
    <x-carte-formulaire icone="key-round" titre="Choisir un nouveau mot de passe" :sous-titre="'Pour votre accès '.$espace.'.'">
        <form method="POST" action="{{ route($routes['action_nouveau']) }}" class="space-y-5" novalidate>
            @csrf
            <input type="hidden" name="token" value="{{ $jeton }}">
            <x-champ nom="email" libelle="Votre courriel" type="email" autocomplete="username" required autofocus
                     aide="Le même que celui qui a reçu le lien." />
            <x-champ nom="password" libelle="Nouveau mot de passe" type="password" autocomplete="new-password" required aide="10 caractères au moins." />
            <x-champ nom="password_confirmation" libelle="Retapez le mot de passe" type="password" autocomplete="new-password" required />
            <x-bouton type="submit" class="w-full"><x-icone nom="circle-check" /> Enregistrer le mot de passe</x-bouton>
        </form>
    </x-carte-formulaire>
</x-layouts.public>
