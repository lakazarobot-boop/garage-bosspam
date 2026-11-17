{{-- Liste d'entrées du journal. $entrees : collection d'ActivityLog (auteur et sujet chargés) ;
     $avecSujet : afficher ou non le sujet (inutile sur la fiche du sujet lui-même). --}}
@php
    use App\Enums\Permission;
    use App\Models\Client;
    use App\Models\Service;
    use App\Models\User;
    use App\Support\Format;
    $avecSujet ??= true;
    $libelleDroit = fn (string $valeur) => Permission::tryFrom($valeur)?->libelle() ?? $valeur;
@endphp
@if ($entrees->isEmpty())
    <p class="text-texte-3">Rien n'a encore été consigné.</p>
@else
    <ol class="space-y-4">
        @foreach ($entrees as $entree)
            @php
                $sujet = $entree->relationLoaded('sujet') ? $entree->sujet : null;
                if ($entree->action->surSoiMeme()) {
                    $auteur = $sujet instanceof Client ? $sujet->nomComplet().' (client)' : ($entree->auteur?->name ?? ($sujet?->name ?? 'Une personne'));
                } else {
                    $auteur = $entree->auteur?->name ?? 'Un ancien membre de l\'équipe';
                }
            @endphp
            <li class="flex gap-3">
                <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-pastille text-marque"><x-icone :nom="$entree->action->icone()" class="size-4" /></span>
                <div class="min-w-0 space-y-0.5">
                    <p>
                        <strong>{{ $auteur }}</strong> {{ $entree->action->libelle() }}
                        @if ($avecSujet && ! $entree->action->surSoiMeme())
                            @if ($sujet instanceof Client && auth('garage')->user()?->can('clients'))
                                <a href="{{ route('garage.clients.show', $sujet) }}" class="font-semibold text-marque underline underline-offset-4">{{ $sujet->nomComplet() }}</a>
                            @elseif ($sujet instanceof Client)
                                <strong>{{ $sujet->nomComplet() }}</strong>
                            @elseif ($sujet instanceof User)
                                <strong>{{ $sujet->name }}</strong>
                            @elseif ($sujet instanceof Service && auth('garage')->user()?->can('services'))
                                <a href="{{ route('garage.services.edit', $sujet) }}" class="font-semibold text-marque underline underline-offset-4">{{ $sujet->name }}</a>
                            @elseif ($sujet instanceof Service || ! empty($entree->details['nom']))
                                <strong>{{ $sujet?->name ?? $entree->details['nom'] }}</strong>
                            @elseif (! empty($entree->details['periode']))
                                <strong>{{ $entree->details['periode'] }}</strong>
                            @elseif (! empty($entree->details['section']))
                                <strong>{{ $entree->details['section'] }}</strong>
                            @elseif ($entree->refSujet())
                                <strong>{{ $entree->refSujet() }}</strong> <span class="text-texte-3">(supprimé)</span>
                            @endif
                        @endif
                    </p>
                    @if (! empty($entree->details['valeurs']))
                        <ul class="text-sm text-texte-2">
                            @foreach ($entree->details['valeurs'] as $champ => $changement)
                                <li>{{ ucfirst($champ) }} : {{ $changement }}</li>
                            @endforeach
                        </ul>
                    @elseif (! empty($entree->details['champs']))
                        <p class="text-sm text-texte-2">Champs modifiés : {{ implode(', ', $entree->details['champs']) }}</p>
                    @endif
                    @if (! empty($entree->details['confirmation']))
                        <p class="text-sm text-texte-2">Heures provisoires confirmées.</p>
                    @endif
                    @if (! empty($entree->details['droits_ajoutes']))
                        <p class="text-sm text-texte-2">Droits accordés : {{ implode(', ', array_map($libelleDroit, $entree->details['droits_ajoutes'])) }}</p>
                    @endif
                    @if (! empty($entree->details['droits_retires']))
                        <p class="text-sm text-texte-2">Droits retirés : {{ implode(', ', array_map($libelleDroit, $entree->details['droits_retires'])) }}</p>
                    @endif
                    <p class="text-sm text-texte-3"><time datetime="{{ $entree->created_at->toIso8601String() }}">{{ Format::dateHeure($entree->created_at) }}</time></p>
                </div>
            </li>
        @endforeach
    </ol>
@endif
