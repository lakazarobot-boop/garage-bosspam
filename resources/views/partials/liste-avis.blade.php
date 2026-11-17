{{-- Liste des avis de la cloche (garage ou client). $avis : notifications ; $nonLus : identifiants encore non lus. --}}
@php use App\Support\Format; @endphp
@if ($avis->isEmpty())
    <p class="rounded-2xl border border-dashed border-bordure-champ bg-carte p-8 text-center text-texte-2">Aucun avis pour l'instant.</p>
@else
    <ul class="divide-y divide-separateur overflow-hidden rounded-2xl border border-separateur bg-carte shadow-douce">
        @foreach ($avis as $un)
            @php($nouveau = in_array($un->id, $nonLus, true))
            <li class="{{ $nouveau ? 'bg-pastille' : '' }}">
                @if (! empty($un->data['lien']))
                    <a href="{{ $un->data['lien'] }}" class="block space-y-1 px-5 py-4 hover:bg-section">
                @else
                    <div class="space-y-1 px-5 py-4">
                @endif
                    <span class="flex flex-wrap items-center gap-2 font-bold {{ ! empty($un->data['lien']) ? 'text-marque' : '' }}">
                        @if ($nouveau)<span class="rounded-full bg-marque px-2 text-sm text-white">Nouveau</span>@endif
                        {{ $un->data['titre'] ?? 'Avis' }}
                    </span>
                    <span class="block text-texte">{{ $un->data['texte'] ?? '' }}</span>
                    <span class="block text-sm text-texte-3">{{ Format::dateHeure($un->created_at) }}</span>
                @if (! empty($un->data['lien'])) </a> @else </div> @endif
            </li>
        @endforeach
    </ul>
@endif
