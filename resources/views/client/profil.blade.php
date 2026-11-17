<x-layouts.client titre="Mon profil">
    <div class="space-y-1">
        <h1 class="text-3xl font-extrabold">Mon profil</h1>
        <p class="text-texte-2">Vos coordonnées et l'adresse où le garage se déplace par défaut.</p>
    </div>

    <form method="POST" action="{{ route('client.profil.update') }}" class="space-y-5 rounded-2xl border border-separateur bg-carte p-6 shadow-douce" novalidate>
        @csrf
        @method('PUT')
        <h2 class="flex items-center gap-2 text-lg font-bold"><x-icone nom="user-round" class="text-marque" /> Coordonnées</h2>
        @include('client._erreurs', ['sac' => $errors->coordonnees])
        <div class="grid gap-5 sm:grid-cols-2">
            <x-champ sac="coordonnees" nom="first_name" libelle="Prénom" :valeur="$client->first_name" autocomplete="given-name" required />
            <x-champ sac="coordonnees" nom="last_name" libelle="Nom" :valeur="$client->last_name" autocomplete="family-name" required />
            <x-champ sac="coordonnees" nom="phone" libelle="Téléphone" type="tel" :valeur="$client->phone" autocomplete="tel" inputmode="tel" facultatif />
        </div>
        <fieldset class="space-y-5">
            <legend class="font-semibold">Adresse d'intervention par défaut</legend>
            <x-champ sac="coordonnees" nom="address_line" libelle="Adresse" :valeur="$client->address_line" autocomplete="street-address" facultatif />
            <div class="grid gap-5 sm:grid-cols-2">
                <x-champ sac="coordonnees" nom="city" libelle="Ville" :valeur="$client->city" autocomplete="address-level2" facultatif />
                <x-champ sac="coordonnees" nom="postal_code" libelle="Code postal" :valeur="$client->postal_code" autocomplete="postal-code" facultatif aide="Il décide des frais de déplacement : gratuit sur l'île de Montréal." />
            </div>
        </fieldset>
        <fieldset class="space-y-2">
            <legend class="font-semibold">Pour vous joindre, le garage préfère</legend>
            @foreach (['courriel' => 'Le courriel', 'telephone' => 'Le téléphone'] as $valeur => $libelle)
                <label class="flex min-h-11 items-center gap-3">
                    <input type="radio" name="contact_preference" value="{{ $valeur }}" class="size-5 accent-marque" @checked(old('contact_preference', $client->contact_preference) === $valeur)> {{ $libelle }}
                </label>
            @endforeach
        </fieldset>
        <x-bouton type="submit"><x-icone nom="check" /> Enregistrer</x-bouton>
    </form>

    <form method="POST" action="{{ route('client.profil.courriel') }}" class="space-y-5 rounded-2xl border border-separateur bg-carte p-6 shadow-douce" novalidate>
        @csrf
        @method('PUT')
        <h2 class="flex items-center gap-2 text-lg font-bold"><x-icone nom="mail" class="text-marque" /> Courriel de connexion</h2>
        <p class="text-texte-2">Actuellement : <strong class="break-all text-texte">{{ $client->email }}</strong>. Si vous le changez, un avis part à cette adresse-ci.</p>
        @include('client._erreurs', ['sac' => $errors->courriel])
        <div class="grid gap-5 sm:grid-cols-2">
            <x-champ nom="email" libelle="Nouveau courriel" type="email" autocomplete="email" :valeur="null" sac="courriel" />
            <x-champ nom="mot_de_passe_courriel" libelle="Votre mot de passe actuel" type="password" autocomplete="current-password" sac="courriel" />
        </div>
        <x-bouton type="submit" variante="secondaire"><x-icone nom="mail" /> Changer mon courriel</x-bouton>
    </form>

    <form method="POST" action="{{ route('client.profil.mot-de-passe') }}" class="space-y-5 rounded-2xl border border-separateur bg-carte p-6 shadow-douce" novalidate>
        @csrf
        @method('PUT')
        <h2 class="flex items-center gap-2 text-lg font-bold"><x-icone nom="lock" class="text-marque" /> Mot de passe</h2>
        @include('client._erreurs', ['sac' => $errors->motDePasse])
        <div class="grid gap-5 sm:grid-cols-3">
            <x-champ nom="mot_de_passe_actuel" libelle="Mot de passe actuel" type="password" autocomplete="current-password" sac="motDePasse" />
            <x-champ nom="password" libelle="Nouveau mot de passe" type="password" autocomplete="new-password" aide="10 caractères au moins." sac="motDePasse" />
            <x-champ nom="password_confirmation" libelle="Le retaper" type="password" autocomplete="new-password" sac="motDePasse" />
        </div>
        <x-bouton type="submit" variante="secondaire"><x-icone nom="lock" /> Changer mon mot de passe</x-bouton>
    </form>

    <section aria-labelledby="titre-donnees" class="space-y-3 rounded-2xl border border-separateur bg-carte p-6 shadow-douce">
        <h2 id="titre-donnees" class="flex items-center gap-2 text-lg font-bold"><x-icone nom="shield-check" class="text-marque" /> Mes données</h2>
        <p class="text-texte-2">Pour obtenir une copie de vos données ou demander leur suppression, appelez le garage au
            <a href="tel:{{ reglage('garage.telephone_lien') }}" class="font-semibold text-marque underline underline-offset-4">{{ reglage('garage.telephone') }}</a>.
            Ces demandes se feront bientôt directement d'ici.</p>
        <p class="text-texte-2">Les rappels de vidange se règlent véhicule par véhicule, dans <a href="{{ route('client.vehicules') }}" class="font-semibold text-marque underline underline-offset-4">Mes véhicules</a>.</p>
    </section>
</x-layouts.client>
