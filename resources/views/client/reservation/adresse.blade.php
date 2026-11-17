<x-etape-reservation etape="adresse" :en-modification="$enModification">
    <form method="POST" action="{{ route('client.reservation.enregistrer', 'adresse') }}" class="space-y-6" novalidate>
        @csrf
        <fieldset class="space-y-5 rounded-2xl border border-separateur bg-carte p-6 shadow-douce" aria-describedby="aide-adresse">
            <legend class="sr-only">Adresse d'intervention</legend>
            <h2 class="flex items-center gap-2 text-lg font-bold"><x-icone nom="map-pin" class="text-marque" /> Où le garage vient-il ?</h2>
            <p id="aide-adresse" class="text-texte-2">Sur l'île de Montréal, le déplacement est gratuit ; ailleurs, des frais s'ajoutent à l'estimation.</p>
            <x-champ nom="address_line" libelle="Adresse" :valeur="$adresse['address_line']" autocomplete="street-address" placeholder="1200, rue Beaubien Est" />
            <div class="grid gap-5 sm:grid-cols-2">
                <x-champ nom="city" libelle="Ville" :valeur="$adresse['city']" autocomplete="address-level2" />
                <x-champ nom="postal_code" libelle="Code postal" :valeur="$adresse['postal_code']" autocomplete="postal-code" placeholder="H2S 1T1" />
            </div>
            <label class="flex min-h-11 items-start gap-3">
                <input type="checkbox" name="par_defaut" value="1" class="mt-1 size-5 accent-marque" @checked(old('par_defaut'))>
                <span>Enregistrer aussi comme mon adresse par défaut</span>
            </label>
        </fieldset>
        <div class="flex flex-col gap-3 sm:flex-row">
            <x-bouton type="submit">Continuer <x-icone nom="chevron-right" /></x-bouton>
            <x-bouton variante="discret" href="{{ route('client.reservation.etape', 'vehicule') }}"><x-icone nom="chevron-left" /> Retour</x-bouton>
        </div>
    </form>
</x-etape-reservation>
