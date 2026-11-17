{{-- Liste déroulante, mêmes règles que <x-champ> (libellé visible, erreur en texte + icône).
     $options : [valeur => libellé]. --}}
@props(['nom', 'libelle', 'options' => [], 'valeur' => null, 'aide' => null, 'sac' => 'default'])
@php($idChamp = 'champ-'.$nom)
@php($erreurs = $errors->getBag($sac))
@php($ancienne = old($nom, $valeur))
@php($ancienne = is_array($ancienne) ? null : $ancienne)
@php($choisi = (string) $ancienne)
@php($decrit = collect([$aide && ! $erreurs->has($nom) ? $idChamp.'-aide' : null, $erreurs->has($nom) ? $idChamp.'-erreur' : null])->filter()->implode(' '))
<div class="space-y-1.5">
    <label for="{{ $idChamp }}" class="block font-semibold">{{ $libelle }}</label>
    <select id="{{ $idChamp }}" name="{{ $nom }}"
            @if ($erreurs->has($nom)) aria-invalid="true" @endif
            @if ($decrit) aria-describedby="{{ $decrit }}" @endif
            {{ $attributes->merge(['class' => 'block min-h-12 w-full rounded-xl border bg-carte px-4 text-texte '.($erreurs->has($nom) ? 'border-erreur' : 'border-bordure-champ')]) }}>
        @foreach ($options as $cle => $texte)
            <option value="{{ $cle }}" @selected($choisi === (string) $cle)>{{ $texte }}</option>
        @endforeach
    </select>
    @if ($aide && ! $erreurs->has($nom))
        <p id="{{ $idChamp }}-aide" class="text-sm text-texte-3">{{ $aide }}</p>
    @endif
    @if ($erreurs->has($nom))
        <p id="{{ $idChamp }}-erreur" class="flex items-start gap-1.5 text-sm font-semibold text-erreur">
            <x-icone nom="circle-alert" class="mt-0.5 size-4 shrink-0" /> {{ $erreurs->first($nom) }}
        </p>
    @endif
</div>
