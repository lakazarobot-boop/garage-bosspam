@php
    use App\Support\Format;
@endphp
<x-layouts.garage :titre="$client->nomComplet()">
    <div class="space-y-3">
        <a href="{{ route('garage.clients') }}" class="inline-flex min-h-11 items-center gap-2 font-semibold text-marque hover:underline"><x-icone nom="arrow-left" /> Clients</a>
        <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
            <div class="space-y-2">
                <h1 class="text-3xl font-extrabold">{{ $client->nomComplet() }}</h1>
                <div class="flex flex-wrap items-center gap-2">
                    <x-statut-client :statut="$client->status" />
                    <span class="rounded-full bg-section px-3 py-1 text-sm font-semibold text-texte-2">{{ $client->ref }}</span>
                </div>
            </div>
            <x-bouton variante="secondaire" href="{{ route('garage.clients.edit', $client) }}"><x-icone nom="pencil" /> Modifier</x-bouton>
        </div>
    </div>

    {{-- ===== ACCÈS À L'ESPACE CLIENT ===== --}}
    <section aria-labelledby="titre-acces" class="space-y-5 rounded-2xl border-2 {{ $client->estInvite() ? 'border-marque' : 'border-separateur' }} bg-carte p-6 shadow-douce">
        <h2 id="titre-acces" class="flex items-center gap-2 text-lg font-bold"><x-icone nom="key-round" class="text-marque" /> Accès à l'espace client</h2>

        @if ($client->estInvite() && $code)
            <div class="flex flex-col gap-4 rounded-2xl bg-pastille p-5 sm:flex-row sm:items-center sm:justify-between">
                <div class="space-y-1">
                    <p class="font-semibold text-texte-2">Code d'activation</p>
                    <p class="font-mono text-3xl font-extrabold tracking-wider text-marque sm:text-4xl" aria-label="Code d'activation : {{ implode(' ', str_split(str_replace('-', ' ', $code))) }}">{{ $code }}</p>
                    <p class="text-sm text-texte-2">Créé le {{ Format::date($client->access_code_generated_at) }} · sans expiration · un seul usage</p>
                </div>
                @if ($client->codeARelancer())
                    <p class="inline-flex items-center gap-1.5 self-start rounded-full bg-refuse-fond px-3 py-1 text-sm font-bold text-refuse"><x-icone nom="bell" class="size-4" /> Pas encore utilisé après {{ \App\Models\Client::JOURS_AVANT_RELANCE }} jours : relancez le client</p>
                @endif
            </div>

            <p class="text-texte-2">Transmettez ce code au client : il va sur la page « Activer mon compte », entre le code, confirme son courriel (<strong>{{ $client->email }}</strong>) et choisit son mot de passe.</p>

            <div class="grid gap-3 sm:grid-cols-3">
                <form method="POST" action="{{ route('garage.clients.envoyer-acces', $client) }}">
                    @csrf
                    <x-bouton type="submit" class="w-full"><x-icone nom="send" /> Envoyer par courriel</x-bouton>
                </form>
                <div x-data="{ copie: false }">
                    <x-bouton variante="secondaire" class="w-full" x-on:click="navigator.clipboard.writeText($refs.message.value).then(() => { copie = true; setTimeout(() => copie = false, 4000) }).catch(() => { $refs.message.select(); document.execCommand('copy'); copie = true })">
                        <x-icone nom="copy" /> <span x-text="copie ? 'Message copié' : 'Copier le message'">Copier le message</span>
                    </x-bouton>
                    <p class="sr-only" aria-live="polite" x-text="copie ? 'Message copié dans le presse-papiers' : ''"></p>
                    <label for="message-acces" class="sr-only">Message à envoyer au client</label>
                    <textarea x-ref="message" id="message-acces" readonly rows="1" class="sr-only" tabindex="-1">{{ $message }}</textarea>
                </div>
                <x-bouton variante="secondaire" href="{{ route('garage.clients.fiche-acces', $client) }}" target="_blank" rel="noopener">
                    <x-icone nom="printer" /> Imprimer la fiche
                </x-bouton>
            </div>

            <details class="rounded-xl border border-separateur">
                <summary class="flex min-h-11 cursor-pointer items-center gap-2 px-4 font-semibold text-marque">Voir le message à coller dans un texto</summary>
                <p class="whitespace-pre-line border-t border-separateur px-4 py-3 text-texte-2">{{ $message }}</p>
            </details>

            <form method="POST" action="{{ route('garage.clients.code', $client) }}"
                  x-data x-on:submit="if (! confirm('Créer un nouveau code ? L\'ancien cessera aussitôt de fonctionner.')) $event.preventDefault()">
                @csrf
                <x-bouton type="submit" variante="discret" class="px-3"><x-icone nom="refresh-cw" /> Régénérer le code</x-bouton>
            </form>
        @elseif ($client->estInvite())
            <p class="flex items-start gap-2 text-attente"><x-icone nom="circle-alert" class="mt-0.5 shrink-0" /> Le code ne peut plus être lu (clé de l'application changée). Créez-en un nouveau.</p>
            <form method="POST" action="{{ route('garage.clients.code', $client) }}">
                @csrf
                <x-bouton type="submit"><x-icone nom="refresh-cw" /> Créer un nouveau code</x-bouton>
            </form>
        @elseif ($client->estActif())
            <dl class="grid gap-4 sm:grid-cols-2">
                <div><dt class="text-sm font-semibold text-texte-3">Compte activé le</dt><dd class="font-semibold">{{ Format::date($client->activated_at) }}</dd></div>
                <div><dt class="text-sm font-semibold text-texte-3">Dernière connexion</dt><dd class="font-semibold">{{ $client->last_login_at ? Format::dateHeure($client->last_login_at) : 'jamais' }}</dd></div>
            </dl>
            <p class="text-texte-2">Le client se connecte avec son courriel et son mot de passe. S'il l'a oublié, il utilise « Mot de passe oublié » sur la page de connexion.</p>
        @else
            <p class="text-texte-2">Compte désactivé : le client ne peut ni se connecter, ni utiliser un code. Ses données sont conservées.</p>
        @endif
    </section>

    <div class="grid gap-6 lg:grid-cols-2">
        {{-- ===== COORDONNÉES ===== --}}
        <section aria-labelledby="titre-coordonnees" class="space-y-4 rounded-2xl border border-separateur bg-carte p-6 shadow-douce">
            <h2 id="titre-coordonnees" class="flex items-center gap-2 text-lg font-bold"><x-icone nom="user-round" class="text-marque" /> Coordonnées</h2>
            <dl class="space-y-3">
                <div>
                    <dt class="text-sm font-semibold text-texte-3">Courriel</dt>
                    <dd><a href="mailto:{{ $client->email }}" class="break-all font-semibold text-marque underline underline-offset-4">{{ $client->email }}</a></dd>
                </div>
                <div>
                    <dt class="text-sm font-semibold text-texte-3">Téléphone</dt>
                    <dd>@if ($client->phone)<a href="tel:{{ Format::lienTelephone($client->phone) }}" class="font-semibold text-marque underline underline-offset-4">{{ $client->phone }}</a>@else <span class="text-texte-3">non renseigné</span>@endif</dd>
                </div>
                <div>
                    <dt class="text-sm font-semibold text-texte-3">Adresse d'intervention</dt>
                    <dd>
                        @if ($client->address_line || $client->city || $client->postal_code)
                            {{ $client->address_line }}<br>{{ trim($client->city.' '.$client->postal_code) }}
                        @else
                            <span class="text-texte-3">non renseignée</span>
                        @endif
                    </dd>
                </div>
                <div>
                    <dt class="text-sm font-semibold text-texte-3">Préférence de contact</dt>
                    <dd>{{ $client->contact_preference === 'telephone' ? 'Par téléphone' : 'Par courriel' }}</dd>
                </div>
            </dl>
        </section>

        {{-- ===== NOTES INTERNES ===== --}}
        <section aria-labelledby="titre-notes" class="space-y-4 rounded-2xl border border-separateur bg-carte p-6 shadow-douce">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 id="titre-notes" class="flex items-center gap-2 text-lg font-bold"><x-icone nom="eye-off" class="text-marque" /> Notes internes</h2>
                <span class="rounded-full bg-termine-fond px-3 py-1 text-sm font-semibold text-termine">Jamais visibles du client</span>
            </div>
            @if ($client->internal_notes)
                <p class="whitespace-pre-line">{{ $client->internal_notes }}</p>
            @else
                <p class="text-texte-3">Aucune note.</p>
            @endif
        </section>
    </div>

    {{-- ===== VÉHICULES, RENDEZ-VOUS ET DEMANDES (étape 3) ===== --}}
    @include('garage.clients._dossier')

    {{-- ===== JOURNAL DE LA FICHE ===== --}}
    <section aria-labelledby="titre-journal" class="space-y-4 rounded-2xl border border-separateur bg-carte p-6 shadow-douce">
        <h2 id="titre-journal" class="flex items-center gap-2 text-lg font-bold"><x-icone nom="scroll-text" class="text-marque" /> Historique de la fiche</h2>
        @include('garage.journal._liste', ['entrees' => $journal, 'avecSujet' => false])
    </section>

    {{-- ===== DÉSACTIVER / RÉACTIVER ===== --}}
    @if ($client->deletion_requested_at)
        <p role="status" class="flex items-start gap-2 rounded-xl bg-attente-fond px-4 py-3 font-semibold text-attente"><x-icone nom="trash-2" class="mt-0.5 shrink-0" />
            <span>Ce client a demandé la suppression de son compte le {{ Format::date($client->deletion_requested_at) }}. À faire au plus tard le {{ Format::date($client->deletion_requested_at->copy()->addDays(30)) }} (Loi 25) ; sinon, elle se fera d'elle-même ce jour-là.</span></p>
    @endif

    @can('employes')
        <section aria-labelledby="titre-loi25" class="space-y-4 rounded-2xl border border-separateur bg-carte p-6 shadow-douce">
            <h2 id="titre-loi25" class="flex items-center gap-2 text-lg font-bold"><x-icone nom="shield-check" class="text-marque" /> Données du client (Loi 25)</h2>
            <p class="text-texte-2">Pour une demande d'accès : toutes ses données, notes internes comprises, dans un fichier JSON. Pour une demande de suppression : tout est détruit, sans retour (seuls des nombres restent dans les statistiques).</p>
            <x-bouton variante="secondaire" href="{{ route('garage.clients.donnees', $client) }}" class="px-4"><x-icone nom="arrow-down" /> Exporter ses données (JSON)</x-bouton>
            <form method="POST" action="{{ route('garage.clients.detruire', $client) }}" class="space-y-3 border-t border-separateur pt-4" novalidate>
                @csrf
                @method('DELETE')
                <x-champ nom="confirmation" libelle="Pour supprimer définitivement, retapez sa référence ({{ $client->ref }})" sac="destruction" autocomplete="off" class="sm:max-w-xs" />
                <x-bouton type="submit" variante="danger" class="px-4"><x-icone nom="trash-2" /> Supprimer définitivement ce client</x-bouton>
            </form>
        </section>
    @endcan

    <section aria-labelledby="titre-compte" class="space-y-3 rounded-2xl border border-separateur bg-carte p-6">
        <h2 id="titre-compte" class="text-lg font-bold">Compte du client</h2>
        @if ($client->status === \App\Enums\StatutClient::Desactive)
            <p class="text-texte-2">Réactiver rend l'accès au client (et son code, s'il n'a jamais activé son compte).</p>
            <form method="POST" action="{{ route('garage.clients.reactiver', $client) }}">
                @csrf
                <x-bouton type="submit" variante="secondaire"><x-icone nom="user-check" /> Réactiver le compte</x-bouton>
            </form>
        @else
            <p class="text-texte-2">Désactiver bloque la connexion et le code du client. Ses données restent au dossier.</p>
            <form method="POST" action="{{ route('garage.clients.desactiver', $client) }}"
                  x-data x-on:submit="if (! confirm(@js('Désactiver le compte de '.$client->nomComplet().' ?'))) $event.preventDefault()">
                @csrf
                <x-bouton type="submit" variante="danger" class="px-3"><x-icone nom="user-x" /> Désactiver le compte</x-bouton>
            </form>
        @endif
    </section>
</x-layouts.garage>
