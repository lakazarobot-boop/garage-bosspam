<x-layouts.public titre="Activer mon compte">
    <x-carte-formulaire icone="user-check" :titre="'Bonjour '.$client->first_name.' !'" sous-titre="Votre code est bon. Il reste à confirmer votre courriel et à choisir votre mot de passe." :large="true">
        <ol class="flex items-center justify-center gap-2 text-sm font-semibold" aria-label="Étapes">
            <li class="flex items-center gap-2 text-confirme"><span class="flex size-7 items-center justify-center rounded-full bg-confirme-fond"><x-icone nom="check" class="size-4" /></span> Code</li>
            <li aria-hidden="true" class="h-px w-6 bg-bordure-champ"></li>
            <li class="flex items-center gap-2 text-marque" aria-current="step"><span class="flex size-7 items-center justify-center rounded-full bg-marque text-white">2</span> Mot de passe</li>
        </ol>

        <form method="POST" action="{{ route('client.activer.enregistrer') }}" class="space-y-5" novalidate>
            @csrf
            <x-champ nom="email" libelle="Votre courriel" type="email" autocomplete="email" required autofocus
                     :aide="'Celui que le garage a noté : '.$client->courrielMasque().'. Il vous servira à vous connecter.'" />
            <x-champ nom="password" libelle="Choisissez un mot de passe" type="password" autocomplete="new-password" required aide="10 caractères au moins." />
            <x-champ nom="password_confirmation" libelle="Retapez le mot de passe" type="password" autocomplete="new-password" required />

            <div class="space-y-1.5">
                <label class="flex items-start gap-3 rounded-xl border {{ $errors->has('consentement') ? 'border-erreur' : 'border-separateur' }} p-4">
                    <input type="checkbox" name="consentement" value="1" class="mt-1 size-5 shrink-0 accent-marque" @checked(old('consentement'))
                           @if ($errors->has('consentement')) aria-invalid="true" aria-describedby="erreur-consentement" @endif required>
                    <span>J'accepte que {{ reglage('garage.nom') }} utilise mes renseignements pour gérer mes véhicules et mes rendez-vous, comme le décrit la
                        <a href="{{ route('confidentialite') }}" target="_blank" rel="noopener" class="font-semibold text-marque underline underline-offset-4">politique de confidentialité</a>.</span>
                </label>
                @error('consentement')
                    <p id="erreur-consentement" class="flex items-start gap-1.5 text-sm font-semibold text-erreur"><x-icone nom="circle-alert" class="mt-0.5 size-4 shrink-0" /> {{ $message }}</p>
                @enderror
            </div>

            <x-bouton type="submit" class="w-full"><x-icone nom="circle-check" /> Activer mon compte</x-bouton>
        </form>

        <p class="text-center text-sm text-texte-3">Ce courriel n'est plus le bon ? Appelez le garage au {{ reglage('garage.telephone') }} pour le faire corriger.</p>
    </x-carte-formulaire>
</x-layouts.public>
