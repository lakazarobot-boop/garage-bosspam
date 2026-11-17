@php
    use App\Support\Format;
    $r = $reglages;
@endphp
<x-layouts.garage titre="Paramètres">
    <div class="space-y-1">
        <h1 class="text-3xl font-extrabold">Paramètres</h1>
        <p class="text-texte-2">Vos réglages en un coup d'œil. Ils servent au calcul des créneaux et aux estimations que voient vos clients.</p>
    </div>
    @include('garage.parametres._onglets')

    <div class="grid gap-6 md:grid-cols-2">
        <article class="space-y-4 rounded-2xl border border-separateur bg-carte p-6 shadow-douce">
            <h2 class="flex items-center gap-3 text-lg font-bold"><span class="flex size-11 items-center justify-center rounded-xl bg-pastille text-marque"><x-icone nom="building-2" /></span> Le garage</h2>
            <dl class="space-y-1 text-texte-2">
                <div><dt class="sr-only">Nom</dt><dd class="font-bold text-texte">{{ $r['garage.nom'] }} <span class="font-normal text-texte-3">({{ $r['garage.nom_legal'] }})</span></dd></div>
                <div><dt class="sr-only">Téléphone</dt><dd>{{ $r['garage.telephone'] }} · {{ $r['garage.courriel'] }}</dd></div>
                <div><dt class="inline font-semibold text-texte">Zone :</dt> <dd class="inline">{{ $r['garage.zone'] }}</dd></div>
                <div><dt class="inline font-semibold text-texte">Adresse postale :</dt> <dd class="inline">{{ $r['garage.adresse_postale'] ?? '—' }}</dd></div>
                <div><dt class="inline font-semibold text-texte">Responsable des renseignements personnels :</dt>
                    <dd class="inline">{{ $r['confidentialite.responsable_nom'] ?? ($responsableParDefaut ? $responsableParDefaut.' (propriétaire, par défaut)' : 'le propriétaire') }}</dd></div>
            </dl>
            @if (blank($r['garage.adresse_postale']))
                <p class="flex items-start gap-2 rounded-xl bg-attente-fond px-3 py-2 text-attente"><x-icone nom="info" class="mt-0.5 shrink-0" /> <span><strong>Adresse postale manquante</strong> : les rappels de vidange ne partent pas (la loi l'exige au bas de ces courriels).</span></p>
            @endif
            <p><a href="{{ route('garage.parametres.garage') }}" class="inline-flex min-h-11 items-center gap-1 font-semibold text-marque underline underline-offset-4">Modifier <x-icone nom="chevron-right" class="size-4" /></a></p>
        </article>

        <article class="space-y-4 rounded-2xl border border-separateur bg-carte p-6 shadow-douce">
            <h2 class="flex items-center gap-3 text-lg font-bold"><span class="flex size-11 items-center justify-center rounded-xl bg-pastille text-marque"><x-icone nom="clock" /></span> Heures d'ouverture</h2>
            @if ($r['heures.confirmees_le'] === null)
                <p class="flex items-start gap-2 rounded-xl bg-attente-fond px-3 py-2 text-attente"><x-icone nom="info" class="mt-0.5 shrink-0" /> <span><strong>Heures provisoires</strong> : vérifiez-les et enregistrez-les une première fois.</span></p>
            @endif
            <dl class="space-y-1">
                @foreach ($heures as $groupe)
                    <div class="flex flex-wrap justify-between gap-x-4"><dt class="font-semibold">{{ $groupe['jours'] }}</dt><dd class="{{ $groupe['ferme'] ? 'text-texte-3' : 'text-texte-2' }}">{{ $groupe['heures'] }}</dd></div>
                @endforeach
            </dl>
            <p><a href="{{ route('garage.parametres.heures') }}" class="inline-flex min-h-11 items-center gap-1 font-semibold text-marque underline underline-offset-4">Modifier <x-icone nom="chevron-right" class="size-4" /></a></p>
        </article>

        <article class="space-y-4 rounded-2xl border border-separateur bg-carte p-6 shadow-douce">
            <h2 class="flex items-center gap-3 text-lg font-bold"><span class="flex size-11 items-center justify-center rounded-xl bg-pastille text-marque"><x-icone nom="calendar-x" /></span> Fermetures</h2>
            @if ($fermetures->isEmpty())
                <p class="text-texte-2">Aucune période bloquée à venir.</p>
            @else
                <ul class="space-y-1 text-texte-2">
                    @foreach ($fermetures as $periode)
                        <li>{{ $periode->libelle() }}</li>
                    @endforeach
                </ul>
                @if ($nombreFermetures > $fermetures->count())
                    <p class="text-sm text-texte-3">et {{ $nombreFermetures - $fermetures->count() }} autre{{ $nombreFermetures - $fermetures->count() > 1 ? 's' : '' }}</p>
                @endif
            @endif
            <p><a href="{{ route('garage.fermetures') }}" class="inline-flex min-h-11 items-center gap-1 font-semibold text-marque underline underline-offset-4">Bloquer ou débloquer une période <x-icone nom="chevron-right" class="size-4" /></a></p>
        </article>

        <article class="space-y-4 rounded-2xl border border-separateur bg-carte p-6 shadow-douce">
            <h2 class="flex items-center gap-3 text-lg font-bold"><span class="flex size-11 items-center justify-center rounded-xl bg-pastille text-marque"><x-icone nom="calendar-range" /></span> Règles des rendez-vous</h2>
            <ul class="space-y-1 text-texte-2">
                <li>Le client modifie ou annule jusqu'à <strong class="text-texte">{{ $r['rdv.delai_modification_heures'] }} h</strong> avant.</li>
                <li>Réservation au moins <strong class="text-texte">{{ $r['rdv.preavis_minimal_heures'] }} h</strong> à l'avance, au plus <strong class="text-texte">{{ $r['rdv.horizon_jours'] }} jours</strong>.</li>
                <li>Créneaux proposés toutes les <strong class="text-texte">{{ Format::duree($r['rdv.pas_minutes']) }}</strong>.</li>
                <li>Au plus <strong class="text-texte">{{ $r['rdv.plafond_a_venir'] }} rendez-vous à venir</strong> par client en ligne.</li>
                <li>Rappel par courriel la veille, à <strong class="text-texte">{{ \App\Support\Format::heureCourte($r['rappels.heure_veille']) }}</strong>.</li>
            </ul>
            <p><a href="{{ route('garage.parametres.regles') }}" class="inline-flex min-h-11 items-center gap-1 font-semibold text-marque underline underline-offset-4">Modifier <x-icone nom="chevron-right" class="size-4" /></a></p>
        </article>

        <article class="space-y-4 rounded-2xl border border-separateur bg-carte p-6 shadow-douce md:col-span-2">
            <h2 class="flex items-center gap-3 text-lg font-bold"><span class="flex size-11 items-center justify-center rounded-xl bg-pastille text-marque"><x-icone nom="map-pin" /></span> Frais de déplacement et taxes</h2>
            <ul class="space-y-1 text-texte-2">
                <li>Île de Montréal : <strong class="text-texte">gratuit</strong> · hors de l'île : <strong class="text-texte">{{ Format::montant($r['deplacement.frais_hors_ile_cents']) }}</strong></li>
                <li>
                    @if ($r['taxes.actives'])
                        Taxes perçues : <strong class="text-texte">TPS {{ Format::taux($r['taxes.tps_taux']) }}</strong> et <strong class="text-texte">TVQ {{ Format::taux($r['taxes.tvq_taux']) }}</strong> — les prix s'affichent « avant taxes ».
                    @else
                        Taxes : <strong class="text-texte">non perçues</strong> — aucune mention de taxes pour vos clients.
                    @endif
                </li>
            </ul>
            <p><a href="{{ route('garage.parametres.frais') }}" class="inline-flex min-h-11 items-center gap-1 font-semibold text-marque underline underline-offset-4">Modifier <x-icone nom="chevron-right" class="size-4" /></a></p>
        </article>
    </div>
</x-layouts.garage>
