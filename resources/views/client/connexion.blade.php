<x-layouts.public titre="Connexion à mon espace" :description="'Connectez-vous à votre espace client '.reglage('garage.nom').' : véhicules, entretien et rendez-vous.'">
    <x-carte-formulaire icone="log-in" titre="Mon espace client" sous-titre="Suivez vos véhicules et vos rendez-vous.">
        <form method="POST" action="{{ route('client.connexion.store') }}" class="space-y-5" novalidate>
            @csrf
            <x-champ nom="email" libelle="Courriel" type="email" autocomplete="username" required autofocus />
            <x-champ nom="password" libelle="Mot de passe" type="password" autocomplete="current-password" required />
            <label class="flex min-h-11 items-center gap-3">
                <input type="checkbox" name="remember" value="1" class="size-5 rounded border-bordure-champ accent-marque">
                <span>Rester connecté sur cet appareil</span>
            </label>
            <x-bouton type="submit" class="w-full"><x-icone nom="log-in" /> Se connecter</x-bouton>
        </form>

        <p class="text-center"><a href="{{ route('client.mot-de-passe.demande') }}" class="inline-flex min-h-11 items-center font-semibold text-marque underline underline-offset-4">Mot de passe oublié ?</a></p>

        <div class="space-y-1 rounded-2xl bg-section p-4 text-center">
            <p class="font-bold">Première visite ?</p>
            <p class="text-texte-2">Le garage vous a remis un code : <a href="{{ route('client.activer') }}" class="font-semibold text-marque underline underline-offset-4">activez votre compte</a>.</p>
        </div>

        <p class="text-center text-texte-2">
            Vous travaillez au garage ? <a href="{{ route('garage.connexion') }}" class="font-semibold text-marque underline underline-offset-4">Connexion du garage</a>
        </p>
    </x-carte-formulaire>
</x-layouts.public>
