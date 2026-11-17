@php
    use App\Support\Format;
    $categories = [
        'avis' => 'avis envoyés (35 mois)', 'avis_en_echec' => 'avis non partis (nouvel essai)', 'avis_politique' => 'clients avisés d\'un changement de politique', 'journaux_serveur' => 'fichiers de journal du serveur', 'comptes_inactifs' => 'comptes inactifs', 'suppressions_demandees' => 'suppressions demandées',
        'clients_corbeille' => 'fiches en corbeille', 'demandes' => 'demandes de visiteurs', 'photos_rendez_vous' => 'photos de rendez-vous',
        'vehicules_corbeille' => 'véhicules en corbeille', 'photos_corbeille' => 'photos en corbeille', 'employes_partis' => 'employés partis',
        'journal' => 'lignes du journal', 'avis_cloche' => 'avis de la cloche',
    ];
@endphp
<x-layouts.garage titre="Conservation — Paramètres">
    <div class="space-y-1">
        <h1 class="text-3xl font-extrabold">Conservation des données</h1>
        <p class="text-texte-2">Ce que le site garde, combien de temps, et ce qu'il a détruit (Loi 25). Les destructions se font seules, chaque nuit ; il n'en reste que des nombres.</p>
    </div>
    @include('garage.parametres._onglets')

    <section aria-labelledby="titre-calendrier" class="space-y-3 rounded-2xl border border-separateur bg-carte p-6 shadow-douce">
        <h2 id="titre-calendrier" class="text-lg font-bold">Calendrier</h2>
        <ul class="divide-y divide-separateur">
            @foreach ([
                ['Compte client, véhicules, rendez-vous, photos de véhicule', $duree['compte_inactif_mois'].' mois sans activité, avis par courriel '.$duree['avis_jours_avant'].' jours avant'],
                ['Suppression demandée par le client', $duree['suppression_demandee_jours'].' jours au plus'],
                ['Demande de visiteur non convertie', $duree['demande_mois'].' mois après le dernier échange'],
                ['Photos jointes à un rendez-vous', $duree['photos_rendez_vous_mois'].' mois après le rendez-vous'],
                ['Véhicule ou photo supprimé par le client', $duree['corbeille_jours'].' jours en corbeille'],
                ['Compte d\'un employé parti', $duree['employe_parti_mois'].' mois après sa désactivation'],
                ['Journal d\'activité, avis de la cloche', $duree['journal_mois'].' mois'],
                ['Sauvegardes de la base', 'rotation de 30 jours, chez l\'hébergeur'],
            ] as [$quoi, $combien])
                <li class="flex flex-col gap-1 py-2 sm:flex-row sm:justify-between"><span class="font-semibold">{{ $quoi }}</span><span class="text-texte-2">{{ $combien }}</span></li>
            @endforeach
        </ul>
    </section>

    <section aria-labelledby="titre-bientot" class="space-y-3 rounded-2xl border border-separateur bg-carte p-6 shadow-douce">
        <h2 id="titre-bientot" class="text-lg font-bold">À venir</h2>
        @if ($suppressions->isEmpty() && $avises->isEmpty() && $bientot === 0)
            <p class="text-texte-2">Rien à venir dans les 30 prochains jours.</p>
        @endif
        @foreach ($suppressions as $c)
            <p><a href="{{ route('garage.clients.show', $c) }}" class="font-semibold text-marque underline underline-offset-4">{{ $c->nomComplet() }}</a> : suppression demandée le {{ Format::dateCourte($c->deletion_requested_at) }}, au plus tard le <strong>{{ Format::dateCourte($c->deletion_requested_at->copy()->addDays($duree['suppression_demandee_jours'])) }}</strong>.</p>
        @endforeach
        @foreach ($avises as $c)
            <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                <p><a href="{{ route('garage.clients.show', $c) }}" class="font-semibold text-marque underline underline-offset-4">{{ $c->nomComplet() }}</a> : avisé le {{ Format::dateCourte($c->retention_notice_sent_at) }} ; détruit vers le {{ Format::dateCourte($c->retention_notice_sent_at->copy()->addDays($duree['avis_jours_avant'])) }}
                    {{ $c->status === \App\Enums\StatutClient::Actif ? 'sans connexion d\'ici là' : 'sauf si vous gardez son dossier (il ne peut pas se connecter)' }}.</p>
                <form method="POST" action="{{ route('garage.conservation.garder', $c) }}" class="shrink-0">
                    @csrf
                    <x-bouton type="submit" variante="secondaire" class="px-4">Garder le dossier<span class="sr-only"> de {{ $c->nomComplet() }}</span></x-bouton>
                </form>
            </div>
        @endforeach
        @if ($bientot > 0)
            <p class="text-texte-2">{{ $bientot }} compte{{ $bientot > 1 ? 's' : '' }} recevr{{ $bientot > 1 ? 'ont' : 'a' }} l'avis des 35 mois dans les 30 prochains jours.</p>
        @endif
    </section>

    <section aria-labelledby="titre-passages" class="space-y-3 rounded-2xl border border-separateur bg-carte p-6 shadow-douce">
        <h2 id="titre-passages" class="text-lg font-bold">Derniers passages</h2>
        @forelse ($passages as $p)
            <div class="space-y-1 border-b border-separateur pb-3 last:border-0">
                <p class="font-semibold">{{ match ($p['tache']) { 'confidentialite:aviser' => 'Avis', 'politique:annoncer-changement' => 'Changement de politique', default => 'Destructions' } }} · {{ Format::dateHeure($p['le']) }}</p>
                @php($faits = array_filter($p['nombres']))
                <p class="text-texte-2">{{ $faits === [] ? 'Rien à faire.' : collect($faits)->map(fn ($n, $cle) => $n.' '.($categories[$cle] ?? $cle))->implode(', ').'.' }}</p>
                @foreach ($p['erreurs'] as $erreur)
                    <p class="flex items-start gap-2 font-semibold text-refuse"><x-icone nom="circle-alert" class="mt-0.5 shrink-0" /> {{ $erreur }}</p>
                @endforeach
            </div>
        @empty
            <p class="text-texte-2">Aucun passage encore. Chez l'hébergeur, les tâches tournent chaque nuit (étape 7).</p>
        @endforelse
    </section>

    @if ($statistiques->isNotEmpty())
        <section aria-labelledby="titre-stats" class="space-y-3 rounded-2xl border border-separateur bg-carte p-6 shadow-douce">
            <h2 id="titre-stats" class="text-lg font-bold">Ce qui reste des données détruites</h2>
            <p class="text-texte-2">Des nombres de rendez-vous par mois, sans aucun renseignement personnel.</p>
            <ul>@foreach ($statistiques as $s)<li>{{ ucfirst(\Illuminate\Support\Carbon::parse($s->month)->locale('fr_CA')->isoFormat('MMMM YYYY')) }} : {{ $s->total }} rendez-vous</li>@endforeach</ul>
        </section>
    @endif
</x-layouts.garage>
