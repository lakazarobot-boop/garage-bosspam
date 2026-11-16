@php($utilisateur = auth('garage')->user())
<x-layouts.garage titre="Accueil">
    <div class="space-y-1">
        <h1 class="text-3xl font-extrabold">Bonjour {{ $utilisateur->prenom() }}</h1>
        <p class="text-texte-2">{{ ucfirst(now()->locale('fr_CA')->isoFormat('dddd D MMMM YYYY')) }}</p>
    </div>

    <div class="grid gap-6 md:grid-cols-2">
        @foreach ([
            ['route', 'La route du jour', 'Vos rendez-vous d\'aujourd\'hui dans l\'ordre, avec l\'adresse et l\'itinéraire.', 4],
            ['inbox', 'À traiter', 'Demandes de visiteurs, rendez-vous en attente, modifications des clients.', 4],
            ['calendar-days', 'Cette semaine', 'Le résumé de votre semaine et les créneaux libres.', 5],
            ['key-round', 'Codes non utilisés', 'Les clients qui n\'ont pas encore activé leur compte.', 1],
        ] as [$icone, $titre, $texte, $etape])
            <article class="space-y-3 rounded-2xl border border-separateur bg-carte p-6 shadow-douce">
                <div class="flex items-center gap-3">
                    <span class="flex size-11 items-center justify-center rounded-xl bg-pastille text-marque"><x-icone :nom="$icone" /></span>
                    <h2 class="text-lg font-bold">{{ $titre }}</h2>
                </div>
                <p class="text-texte-2">{{ $texte }}</p>
                <p class="text-sm font-semibold text-attente">Arrive à l'étape {{ $etape }}</p>
            </article>
        @endforeach
    </div>

    <section class="space-y-4 rounded-2xl border border-separateur bg-carte p-6 shadow-douce" aria-labelledby="titre-droits">
        <div class="flex items-center gap-3">
            <span class="flex size-11 items-center justify-center rounded-xl bg-confirme-fond text-confirme"><x-icone nom="badge-check" /></span>
            <h2 id="titre-droits" class="text-lg font-bold">Vos droits dans le tableau de bord</h2>
        </div>
        @if ($utilisateur->estProprietaire())
            <p class="text-texte-2">Propriétaire : vous avez tous les droits, y compris la gestion des employés et le journal d'activité.</p>
        @endif
        <ul class="grid gap-3 sm:grid-cols-2">
            @foreach (\App\Enums\Permission::cases() as $permission)
                @php($accorde = $utilisateur->aLeDroit($permission))
                <li class="flex items-start gap-3 rounded-xl px-3 py-2 {{ $accorde ? 'bg-confirme-fond text-confirme' : 'bg-termine-fond text-termine' }}">
                    <x-icone :nom="$accorde ? 'circle-check' : 'lock'" class="mt-0.5" />
                    <span>
                        <span class="block font-bold">{{ $permission->libelle() }} — {{ $accorde ? 'accordé' : 'non accordé' }}</span>
                        <span class="block text-sm">{{ $permission->description() }}</span>
                    </span>
                </li>
            @endforeach
        </ul>
    </section>
</x-layouts.garage>
