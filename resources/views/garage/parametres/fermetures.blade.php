@php
    use App\Support\Format;
    $type = old('type', $prerempli['type']);
@endphp
<x-layouts.garage titre="Fermetures">
    <div class="space-y-1">
        <h1 class="text-3xl font-extrabold">Fermetures</h1>
        <p class="text-texte-2">Vacances, journée pleine, rendez-vous pris au téléphone : bloquez la période, aucun client ne pourra y réserver.</p>
    </div>
    @include('garage.parametres._onglets')

    <form method="POST" action="{{ route('garage.fermetures.store') }}" class="space-y-5 rounded-2xl border border-separateur bg-carte p-6 shadow-douce" novalidate
          x-data="{ type: @js($type) }" aria-labelledby="titre-bloquer">
        @csrf
        <h2 id="titre-bloquer" class="flex items-center gap-2 text-lg font-bold"><x-icone nom="calendar-x" class="text-marque" /> Bloquer une période</h2>
        <fieldset class="space-y-3">
            <legend class="font-semibold">Quoi bloquer ?</legend>
            <div class="grid gap-3 sm:grid-cols-2">
                <label class="flex items-start gap-3 rounded-xl border border-separateur p-4 has-[:checked]:border-marque has-[:checked]:bg-pastille">
                    <input type="radio" name="type" value="jours" x-model="type" class="mt-1 size-5 shrink-0 accent-marque" @checked($type === 'jours')>
                    <span><span class="block font-bold">Des journées entières</span><span class="block text-texte-2">Un jour, ou du premier au dernier jour inclus.</span></span>
                </label>
                <label class="flex items-start gap-3 rounded-xl border border-separateur p-4 has-[:checked]:border-marque has-[:checked]:bg-pastille">
                    <input type="radio" name="type" value="plage" x-model="type" class="mt-1 size-5 shrink-0 accent-marque" @checked($type === 'plage')>
                    <span><span class="block font-bold">Quelques heures</span><span class="block text-texte-2">Une plage d'heures, un jour donné.</span></span>
                </label>
            </div>
        </fieldset>

        <div x-show="type === 'jours'" class="grid gap-5 sm:grid-cols-2" @if ($type !== 'jours') x-cloak @endif>
            <x-champ nom="date_debut" libelle="Premier jour" type="date" :min="today()->toDateString()" :valeur="$prerempli['date']" />
            <x-champ nom="date_fin" libelle="Dernier jour (inclus)" type="date" :min="today()->toDateString()" :valeur="$prerempli['date_fin']" />
        </div>
        <div x-show="type === 'plage'" class="grid gap-5 sm:grid-cols-3" @if ($type !== 'plage') x-cloak @endif>
            <x-champ nom="date" libelle="Jour" type="date" :min="today()->toDateString()" :valeur="$prerempli['date']" />
            <x-champ nom="heure_debut" libelle="De" type="time" step="900" :valeur="$prerempli['heure_debut']" />
            <x-champ nom="heure_fin" libelle="À" type="time" step="900" :valeur="$prerempli['heure_fin']" />
        </div>
        @if (session('conflits'))
            <div role="alert" class="space-y-2 rounded-xl bg-attente-fond px-4 py-3 text-attente">
                <p class="flex items-start gap-2 font-bold"><x-icone nom="circle-alert" class="mt-0.5 shrink-0" /> Rien n'est encore bloqué : {{ count(session('conflits')) }} rendez-vous {{ count(session('conflits')) > 1 ? 'sont déjà pris' : 'est déjà pris' }} pendant cette période.</p>
                <ul class="list-disc space-y-0.5 pl-12">
                    @foreach (session('conflits') as $conflit)
                        <li>{{ $conflit['quand'] }} · {{ $conflit['service'] }} · {{ $conflit['statut'] }} ({{ $conflit['ref'] }})</li>
                    @endforeach
                </ul>
                <p>Bloquer n'annule pas ces rendez-vous : vous devrez les reprendre avec les clients.</p>
                <label class="flex min-h-11 items-center gap-3 font-semibold text-texte">
                    <input type="checkbox" name="bloquer_quand_meme" value="1" class="size-5 accent-marque"> Je bloque quand même cette période
                </label>
            </div>
        @endif
        <x-champ nom="reason" libelle="Motif" maxlength="120" placeholder="Vacances"
                 aide="Pour vous et l'équipe seulement. Restez général : n'écrivez pas le nom d'un client." />
        <x-bouton type="submit"><x-icone nom="calendar-x" /> Bloquer cette période</x-bouton>
    </form>

    <section class="space-y-4" aria-labelledby="titre-periodes">
        <h2 id="titre-periodes" class="text-xl font-bold">Périodes bloquées, en cours et à venir</h2>
        @if ($periodes->isEmpty())
            <p class="rounded-2xl border border-dashed border-bordure-champ bg-carte p-6 text-center text-texte-2">Aucune période bloquée.</p>
        @else
            <ul class="divide-y divide-separateur overflow-hidden rounded-2xl border border-separateur bg-carte shadow-douce">
                @foreach ($periodes as $periode)
                    <li class="flex flex-col gap-3 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
                        <div class="min-w-0 space-y-0.5">
                            <p class="font-bold">{{ $periode->libelle() }}</p>
                            <p class="text-texte-2">{{ $periode->reason }}</p>
                            <p class="text-sm text-texte-3">Bloquée par {{ $periode->auteur?->name ?? 'un ancien membre de l\'équipe' }}, le {{ Format::dateCourte($periode->created_at) }}</p>
                        </div>
                        <form method="POST" action="{{ route('garage.fermetures.destroy', $periode) }}" class="shrink-0">
                            @csrf
                            @method('DELETE')
                            <x-bouton type="submit" variante="danger" class="px-4" aria-label="Débloquer : {{ $periode->libelle() }}"><x-icone nom="trash-2" /> Débloquer</x-bouton>
                        </form>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</x-layouts.garage>
