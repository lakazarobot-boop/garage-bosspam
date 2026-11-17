{{-- Sous-menu des paramètres. Chaque lien n'apparaît que si la personne y a droit (la route le vérifie aussi). --}}
@php
    $onglets = array_values(array_filter([
        ['garage.parametres', 'Vue d\'ensemble', 'parametres'],
        ['garage.parametres.garage', 'Le garage', 'parametres'],
        ['garage.parametres.heures', 'Heures', 'parametres'],
        ['garage.fermetures', 'Fermetures', 'fermetures'],
        ['garage.parametres.regles', 'Rendez-vous', 'parametres'],
        ['garage.parametres.frais', 'Frais et taxes', 'parametres'],
        ['garage.conservation', 'Conservation', 'employes'], // propriétaire seulement (Loi 25)
    ], fn ($o) => auth('garage')->user()->can($o[2])));
@endphp
@if (count($onglets) > 1)
    <nav aria-label="Sections des paramètres" class="-mx-4 overflow-x-auto px-4 sm:mx-0 sm:px-0">
        <ul class="flex gap-2">
            @foreach ($onglets as [$route, $libelle])
                @php($actif = request()->routeIs($route))
                <li>
                    <a href="{{ route($route) }}" @if ($actif) aria-current="page" @endif
                       class="inline-flex min-h-11 items-center rounded-full border px-4 font-semibold whitespace-nowrap {{ $actif ? 'border-marque bg-marque text-white' : 'border-separateur bg-carte text-texte-2 hover:border-marque hover:text-marque' }}">{{ $libelle }}</a>
                </li>
            @endforeach
        </ul>
    </nav>
@endif
