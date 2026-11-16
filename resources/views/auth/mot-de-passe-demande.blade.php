<x-layouts.public titre="Mot de passe oublié">
    <x-carte-formulaire icone="lock" titre="Mot de passe oublié" :sous-titre="'Entrez le courriel '.$espace.' : nous vous envoyons un lien pour choisir un nouveau mot de passe.'">
        <form method="POST" action="{{ route($routes['action_demande']) }}" class="space-y-5" novalidate>
            @csrf
            <x-champ nom="email" libelle="Courriel" type="email" autocomplete="email" required autofocus />
            <x-bouton type="submit" class="w-full"><x-icone nom="send" /> Recevoir le lien</x-bouton>
        </form>
        <p class="text-center"><a href="{{ route($routes['connexion']) }}" class="inline-flex min-h-11 items-center gap-2 font-semibold text-marque underline underline-offset-4"><x-icone nom="arrow-left" /> Retour à la connexion</a></p>
    </x-carte-formulaire>
</x-layouts.public>
