@php
    use App\Http\Requests\Garage\ParametresReglesRequest;
    use App\Support\Format;
    $r = $reglages;
    $pas = collect(ParametresReglesRequest::PAS)->mapWithKeys(fn ($m) => [$m => 'Toutes les '.Format::duree($m)])->all();
@endphp
<x-layouts.garage titre="Règles des rendez-vous — Paramètres">
    <div class="space-y-1">
        <h1 class="text-3xl font-extrabold">Règles des rendez-vous</h1>
        <p class="text-texte-2">Elles décident des créneaux proposés aux clients et de ce qu'ils peuvent changer eux-mêmes.</p>
    </div>
    @include('garage.parametres._onglets')

    <form method="POST" action="{{ route('garage.parametres.regles.update') }}" class="space-y-8" novalidate>
        @csrf
        @method('PUT')
        <fieldset class="space-y-5 rounded-2xl border border-separateur bg-carte p-6 shadow-douce">
            <legend class="sr-only">Règles</legend>
            <div class="grid gap-5 sm:grid-cols-2">
                <x-champ nom="delai_modification_heures" libelle="Modification par le client, jusqu'à (heures avant)" type="number" min="0" max="168" inputmode="numeric"
                         :valeur="$r['rdv.delai_modification_heures']" aide="Passé ce délai, le client doit vous appeler. 48 h par défaut." />
                <x-champ nom="preavis_minimal_heures" libelle="Préavis minimal (heures)" type="number" min="0" max="168" inputmode="numeric"
                         :valeur="$r['rdv.preavis_minimal_heures']" aide="Un client ne peut pas réserver un créneau qui commence plus tôt." />
                <x-champ nom="horizon_jours" libelle="Réservation au plus (jours à l'avance)" type="number" min="7" max="365" inputmode="numeric"
                         :valeur="$r['rdv.horizon_jours']" aide="60 jours par défaut, comme en juin." />
                <x-champ-choix nom="pas_minutes" libelle="Créneaux proposés" :options="$pas" :valeur="$r['rdv.pas_minutes']"
                               aide="À partir de l'heure d'ouverture : 8 h, 8 h 30, 9 h…" />
                <x-champ nom="plafond_a_venir" libelle="Rendez-vous à venir par client, en ligne (au plus)" type="number" min="1" max="10" inputmode="numeric"
                         :valeur="$r['rdv.plafond_a_venir']" aide="Au-delà, le client doit vous appeler. Vous pouvez toujours en ajouter vous-même. 3 par défaut." />
                <x-champ nom="heure_rappel" libelle="Rappel par courriel la veille, à" type="time" step="900" min="07:00" max="21:00"
                         :valeur="$r['rappels.heure_veille']" aide="Aux rendez-vous confirmés du lendemain. 17 h par défaut." />
            </div>
        </fieldset>
        <x-bouton type="submit"><x-icone nom="check" /> Enregistrer</x-bouton>
    </form>
</x-layouts.garage>
