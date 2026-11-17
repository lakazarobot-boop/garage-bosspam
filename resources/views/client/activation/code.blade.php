<x-layouts.public titre="Activer mon compte" :description="'Activez votre espace client '.reglage('garage.nom').' avec le code reçu du garage.'">
    <x-carte-formulaire icone="key-round" titre="Activer mon compte" sous-titre="Entrez le code que le garage vous a remis, par courriel, par texto ou sur papier.">
        <ol class="flex items-center justify-center gap-2 text-sm font-semibold" aria-label="Étapes">
            <li class="flex items-center gap-2 text-marque" aria-current="step"><span class="flex size-7 items-center justify-center rounded-full bg-marque text-white">1</span> Code</li>
            <li aria-hidden="true" class="h-px w-6 bg-bordure-champ"></li>
            <li class="flex items-center gap-2 text-texte-3"><span class="flex size-7 items-center justify-center rounded-full border-2 border-bordure-champ">2</span> Mot de passe</li>
        </ol>

        <form method="POST" action="{{ route('client.activer.code') }}" class="space-y-5" novalidate>
            @csrf
            <x-champ nom="code" libelle="Code d'activation" autocomplete="one-time-code" autocapitalize="characters" spellcheck="false" required autofocus
                     placeholder="BP-XXXX-XXXX" aide="Majuscules, tirets et espaces : peu importe."
                     class="font-mono text-xl tracking-wider uppercase" />
            <x-bouton type="submit" class="w-full">Continuer <x-icone nom="chevron-right" /></x-bouton>
        </form>

        <div class="space-y-2 border-t border-separateur pt-5 text-center">
            <p class="text-texte-2">Votre compte est déjà activé ? <a href="{{ route('client.connexion') }}" class="font-semibold text-marque underline underline-offset-4">Connectez-vous</a></p>
            <p class="text-texte-2">Pas de code ? Appelez-nous au <a href="tel:{{ reglage('garage.telephone_lien') }}" class="font-semibold text-marque underline underline-offset-4">{{ reglage('garage.telephone') }}</a></p>
        </div>
    </x-carte-formulaire>
</x-layouts.public>
