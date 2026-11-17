{{-- Formulaire commun « Nouveau client » et « Modifier ». --}}
<div class="space-y-8">
    <fieldset class="space-y-5 rounded-2xl border border-separateur bg-carte p-6 shadow-douce">
        <legend class="sr-only">Identité et contact</legend>
        <h2 class="flex items-center gap-2 text-lg font-bold"><x-icone nom="user-round" class="text-marque" /> Identité et contact</h2>
        <div class="grid gap-5 sm:grid-cols-2">
            <x-champ nom="first_name" libelle="Prénom" :valeur="$client->first_name" autocomplete="off" required />
            <x-champ nom="last_name" libelle="Nom" :valeur="$client->last_name" autocomplete="off" required />
        </div>
        @if ($client->exists && $client->aEteActive() && ! auth('garage')->user()->estProprietaire())
            <x-champ nom="email" libelle="Courriel" type="email" :valeur="$client->email" readonly
                     aide="Le client a activé son compte : seul le propriétaire peut changer son courriel." />
        @else
            <x-champ nom="email" libelle="Courriel" type="email" :valeur="$client->email" autocomplete="off" required
                     :aide="$client->exists && $client->aEteActive()
                        ? 'Le client se connecte avec ce courriel. Si vous le changez, son ancienne adresse sera prévenue.'
                        : 'Obligatoire : c\'est l\'identifiant du client et l\'adresse des avis de rendez-vous.'" />
        @endif
        <x-champ nom="phone" libelle="Téléphone" type="tel" :valeur="$client->phone" inputmode="tel" autocomplete="off" facultatif aide="Par exemple 514-555-0123." />

        <fieldset class="space-y-2">
            <legend class="font-semibold">Préférence de contact</legend>
            <div class="flex flex-col gap-2 sm:flex-row sm:gap-6">
                @foreach (['courriel' => 'Par courriel', 'telephone' => 'Par téléphone'] as $valeur => $libelle)
                    <label class="flex min-h-11 items-center gap-3">
                        <input type="radio" name="contact_preference" value="{{ $valeur }}" class="size-5 accent-marque"
                               @checked(old('contact_preference', $client->contact_preference ?? 'courriel') === $valeur)>
                        <span>{{ $libelle }}</span>
                    </label>
                @endforeach
            </div>
            @error('contact_preference')
                <p class="flex items-start gap-1.5 text-sm font-semibold text-erreur"><x-icone nom="circle-alert" class="mt-0.5 size-4" /> {{ $message }}</p>
            @enderror
        </fieldset>
    </fieldset>

    <fieldset class="space-y-5 rounded-2xl border border-separateur bg-carte p-6 shadow-douce">
        <legend class="sr-only">Adresse d'intervention</legend>
        <div class="space-y-1">
            <h2 class="flex items-center gap-2 text-lg font-bold"><x-icone nom="map-pin" class="text-marque" /> Adresse d'intervention par défaut</h2>
            <p class="text-texte-2">Proposée à chaque rendez-vous, modifiable par rendez-vous. Le client peut aussi la compléter lui-même.</p>
        </div>
        <x-champ nom="address_line" libelle="Adresse" :valeur="$client->address_line" autocomplete="off" facultatif aide="Numéro, rue et appartement." />
        <div class="grid gap-5 sm:grid-cols-2">
            <x-champ nom="city" libelle="Ville" :valeur="$client->city" autocomplete="off" facultatif />
            <x-champ nom="postal_code" libelle="Code postal" :valeur="$client->postal_code" autocomplete="off" facultatif aide="Sert à savoir si l'adresse est sur l'île de Montréal." />
        </div>
    </fieldset>

    <fieldset class="space-y-5 rounded-2xl border border-separateur bg-carte p-6 shadow-douce">
        <legend class="sr-only">Notes internes</legend>
        <h2 class="flex items-center gap-2 text-lg font-bold"><x-icone nom="eye-off" class="text-marque" /> Notes internes</h2>
        <x-champ-zone nom="internal_notes" libelle="Notes du garage" :valeur="$client->internal_notes" facultatif
                      aide="Jamais visibles du client. N'y notez que ce qui sert au travail (accès, stationnement, préférences)." />
    </fieldset>
</div>
