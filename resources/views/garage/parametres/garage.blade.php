@php($r = $reglages)
<x-layouts.garage titre="Le garage — Paramètres">
    <div class="space-y-1">
        <h1 class="text-3xl font-extrabold">Le garage</h1>
        <p class="text-texte-2">Ces coordonnées s'affichent sur le site et au bas de chaque courriel.</p>
    </div>
    @include('garage.parametres._onglets')

    <form method="POST" action="{{ route('garage.parametres.garage.update') }}" class="space-y-8" novalidate>
        @csrf
        @method('PUT')
        <fieldset class="space-y-5 rounded-2xl border border-separateur bg-carte p-6 shadow-douce">
            <legend class="sr-only">Coordonnées</legend>
            <h2 class="flex items-center gap-2 text-lg font-bold"><x-icone nom="building-2" class="text-marque" /> Coordonnées</h2>
            <div class="grid gap-5 sm:grid-cols-2">
                <x-champ nom="nom" libelle="Nom affiché" :valeur="$r['garage.nom']" maxlength="60" required />
                <x-champ nom="nom_legal" libelle="Nom légal de l'entreprise" :valeur="$r['garage.nom_legal']" maxlength="80" required />
                <x-champ nom="telephone" libelle="Téléphone" type="tel" :valeur="$r['garage.telephone']" autocomplete="off" required />
                <x-champ nom="courriel" libelle="Courriel" type="email" :valeur="$r['garage.courriel']" autocomplete="off" required />
            </div>
            <x-champ nom="zone" libelle="Zone desservie" :valeur="$r['garage.zone']" maxlength="60" required aide="Par exemple : Grand Montréal." />
            <x-champ nom="adresse_postale" libelle="Adresse postale" :valeur="$r['garage.adresse_postale']" maxlength="160" facultatif autocomplete="off"
                     aide="Exigée par la loi (LCAP) au bas des rappels de vidange. Une case postale suffit. Laissée vide : aucun rappel de vidange ne part." />
        </fieldset>

        <fieldset class="space-y-5 rounded-2xl border border-separateur bg-carte p-6 shadow-douce" aria-describedby="aide-responsable">
            <legend class="sr-only">Protection des renseignements personnels</legend>
            <h2 class="flex items-center gap-2 text-lg font-bold"><x-icone nom="shield-check" class="text-marque" /> Protection des renseignements personnels</h2>
            <p id="aide-responsable" class="text-texte-2">
                La Loi 25 demande un responsable désigné, nommé dans la politique de confidentialité.
                Laissé vide, c'est le propriétaire{{ $responsableParDefaut ? ' : '.$responsableParDefaut : '' }}.
            </p>
            @if (auth('garage')->user()->estProprietaire())
                <div class="grid gap-5 sm:grid-cols-2">
                    <x-champ nom="responsable_nom" libelle="Nom du responsable" :valeur="$r['confidentialite.responsable_nom']" maxlength="80" facultatif autocomplete="off" />
                    <x-champ nom="responsable_courriel" libelle="Courriel pour les demandes" type="email" :valeur="$r['confidentialite.responsable_courriel']" facultatif autocomplete="off"
                             aide="Laissé vide : le courriel du garage." />
                </div>
            @else
                <dl class="space-y-1 text-texte-2">
                    <div><dt class="inline font-semibold text-texte">Responsable :</dt> <dd class="inline">{{ $r['confidentialite.responsable_nom'] ?? ($responsableParDefaut ?? 'le propriétaire') }}</dd></div>
                    <div><dt class="inline font-semibold text-texte">Courriel pour les demandes :</dt> <dd class="inline">{{ $r['confidentialite.responsable_courriel'] ?? $r['garage.courriel'] }}</dd></div>
                </dl>
                <p class="flex items-start gap-2 text-texte-2"><x-icone nom="lock" class="mt-0.5 shrink-0 text-texte-3" /> Seul le propriétaire désigne le responsable : la loi confie cette fonction à la plus haute autorité de l'entreprise.</p>
            @endif
        </fieldset>

        <x-bouton type="submit"><x-icone nom="check" /> Enregistrer</x-bouton>
    </form>
</x-layouts.garage>
