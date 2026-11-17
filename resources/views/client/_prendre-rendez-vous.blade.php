{{-- « Prendre rendez-vous », ou, plafond atteint, comment en avoir un autre (décision du créateur, 2026-11-17) ;
     suppression du compte demandée : pas de nouveau rendez-vous (revue Pat, étape 6, D9). --}}
@if (auth('client')->user()?->deletion_requested_at)
    <p class="flex max-w-sm items-start gap-2 rounded-xl border border-separateur bg-section px-4 py-3 text-texte-2">
        <x-icone nom="info" class="mt-0.5 shrink-0 text-marque" />
        <span>Vous avez demandé la suppression de votre compte. Pour prendre un rendez-vous, annulez d'abord la demande dans votre
            <a href="{{ route('client.profil') }}" class="font-semibold text-marque underline underline-offset-4">profil</a>.</span>
    </p>
@elseif ($plafondAtteint)
    @php $plafond = (int) reglage('rdv.plafond_a_venir'); @endphp
    <p class="flex max-w-sm items-start gap-2 rounded-xl border border-separateur bg-section px-4 py-3 text-texte-2">
        <x-icone nom="info" class="mt-0.5 shrink-0 text-marque" />
        <span>{{ $plafond === 1 ? 'Vous avez un rendez-vous à venir' : "Vous avez {$plafond} rendez-vous à venir" }}, le maximum en ligne.
            Pour un autre, appelez le <a href="tel:{{ reglage('garage.telephone_lien') }}" class="font-semibold whitespace-nowrap text-marque underline underline-offset-4">{{ reglage('garage.telephone') }}</a>.</span>
    </p>
@else
    <x-bouton href="{{ route('client.reservation.nouvelle') }}"><x-icone nom="calendar-check" /> Prendre rendez-vous</x-bouton>
@endif
