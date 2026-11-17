{{-- Zone de texte (plusieurs lignes), mêmes règles que <x-champ>. --}}
@props(['nom', 'libelle', 'aide' => null, 'valeur' => null, 'facultatif' => false, 'lignes' => 4, 'sac' => 'default'])
@php($idChamp = 'champ-'.$nom)
@php($erreurs = $errors->getBag($sac))
@php($ancienne = old($nom, $valeur))
@php($ancienne = is_array($ancienne) ? null : $ancienne)
@php($decrit = collect([$aide && ! $erreurs->has($nom) ? $idChamp.'-aide' : null, $erreurs->has($nom) ? $idChamp.'-erreur' : null])->filter()->implode(' '))
<div class="space-y-1.5">
    <label for="{{ $idChamp }}" class="block font-semibold">
        {{ $libelle }} @if ($facultatif)<span class="font-normal text-texte-3">(facultatif)</span>@endif
    </label>
    @if ($aide && ! $erreurs->has($nom))
        <p id="{{ $idChamp }}-aide" class="text-sm text-texte-3">{{ $aide }}</p>
    @endif
    <textarea id="{{ $idChamp }}" name="{{ $nom }}" rows="{{ $lignes }}"
              @if ($erreurs->has($nom)) aria-invalid="true" @endif
              @if ($decrit) aria-describedby="{{ $decrit }}" @endif
              {{ $attributes->merge(['class' => 'block w-full rounded-xl border bg-carte px-4 py-3 text-texte '.($erreurs->has($nom) ? 'border-erreur' : 'border-bordure-champ')]) }}>{{ $ancienne }}</textarea>
    @if ($erreurs->has($nom))
        <p id="{{ $idChamp }}-erreur" class="flex items-start gap-1.5 text-sm font-semibold text-erreur">
            <x-icone nom="circle-alert" class="mt-0.5 size-4 shrink-0" /> {{ $erreurs->first($nom) }}
        </p>
    @endif
</div>
