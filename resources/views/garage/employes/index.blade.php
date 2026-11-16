@php
    use App\Support\Format;
@endphp
<x-layouts.garage titre="Employés">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div class="space-y-1">
            <h1 class="text-3xl font-extrabold">Employés et droits</h1>
            <p class="text-texte-2">Invitez un employé par courriel et cochez ce qu'il peut faire. Vous seul gérez l'équipe.</p>
        </div>
        <x-bouton href="{{ route('garage.employes.create') }}"><x-icone nom="user-plus" /> Inviter un employé</x-bouton>
    </div>

    <ul class="space-y-4">
        @foreach ($equipe as $membre)
            @php
                [$classeEtat, $iconeEtat] = match ($membre->etat()) {
                    'Actif' => ['bg-confirme-fond text-confirme', 'circle-check'],
                    'Invitation envoyée' => ['bg-attente-fond text-attente', 'mail'],
                    default => ['bg-termine-fond text-termine', 'user-x'],
                };
            @endphp
            <li class="space-y-4 rounded-2xl border border-separateur bg-carte p-5 shadow-douce sm:p-6">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                    <div class="min-w-0 space-y-1">
                        <p class="text-lg font-bold">{{ $membre->name }} @if ($membre->is(auth('garage')->user()))<span class="font-normal text-texte-3">(vous)</span>@endif</p>
                        <p class="truncate text-texte-2">{{ $membre->email }}</p>
                        <p class="text-sm text-texte-3">
                            {{ $membre->role->libelle() }} ·
                            @if ($membre->aRejoint())
                                dernière connexion : {{ $membre->last_login_at ? Format::dateHeure($membre->last_login_at) : 'jamais' }}
                            @else
                                invité le {{ Format::date($membre->invited_at) }}
                            @endif
                        </p>
                    </div>
                    <span class="inline-flex shrink-0 items-center gap-1.5 self-start rounded-full px-3 py-1 text-sm font-bold {{ $classeEtat }}"><x-icone :nom="$iconeEtat" class="size-4" /> {{ $membre->etat() }}</span>
                </div>

                @if ($membre->estProprietaire())
                    <p class="text-texte-2">Tous les droits, y compris l'équipe et le journal d'activité.</p>
                @else
                    @php($droits = $membre->droitsCoches())
                    <ul class="flex flex-wrap gap-2" aria-label="Droits de {{ $membre->name }}">
                        @forelse ($droits as $droit)
                            <li class="rounded-full bg-pastille px-3 py-1 text-sm font-semibold text-proposition">{{ $droit->libelle() }}</li>
                        @empty
                            <li class="text-texte-3">Aucun droit coché : il ne voit que l'accueil du tableau de bord.</li>
                        @endforelse
                    </ul>

                    <div class="flex flex-wrap gap-2 border-t border-separateur pt-4">
                        <x-bouton variante="secondaire" href="{{ route('garage.employes.edit', $membre) }}" class="px-4"><x-icone nom="pencil" /> Modifier les droits</x-bouton>
                        @if ($membre->is_active && ! $membre->aRejoint())
                            <form method="POST" action="{{ route('garage.employes.invitation', $membre) }}">
                                @csrf
                                <x-bouton type="submit" variante="discret" class="px-4"><x-icone nom="send" /> Renvoyer l'invitation</x-bouton>
                            </form>
                        @endif
                        @if ($membre->is_active)
                            <form method="POST" action="{{ route('garage.employes.desactiver', $membre) }}"
                                  x-data x-on:submit="if (! confirm(@js('Désactiver l\'accès de '.$membre->name.' ? Il sera déconnecté aussitôt.'))) $event.preventDefault()">
                                @csrf
                                <x-bouton type="submit" variante="danger" class="px-4"><x-icone nom="user-x" /> Désactiver l'accès</x-bouton>
                            </form>
                        @else
                            <form method="POST" action="{{ route('garage.employes.reactiver', $membre) }}">
                                @csrf
                                <x-bouton type="submit" variante="discret" class="px-4"><x-icone nom="user-check" /> Réactiver l'accès</x-bouton>
                            </form>
                        @endif
                    </div>
                @endif
            </li>
        @endforeach
    </ul>
</x-layouts.garage>
