{{-- Champ de formulaire : libellé toujours visible (charte § 7, règle 5), bordure 3,23:1,
     erreur en texte + icône (jamais par la couleur seule). --}}
@props(['nom', 'libelle', 'type' => 'text', 'aide' => null, 'valeur' => null, 'facultatif' => false, 'sac' => 'default'])
@php($idChamp = 'champ-'.$nom)
@php($erreurs = $errors->getBag($sac))
@php($ancienne = old($nom, $valeur))
@php($ancienne = is_array($ancienne) ? null : $ancienne)
@php($decrit = collect([$aide && ! $erreurs->has($nom) ? $idChamp.'-aide' : null, $erreurs->has($nom) ? $idChamp.'-erreur' : null])->filter()->implode(' '))
<div class="space-y-1.5">
    <label for="{{ $idChamp }}" class="block font-semibold">
        {{ $libelle }} @if ($facultatif)<span class="font-normal text-texte-3">(facultatif)</span>@endif
    </label>
    @if ($type === 'password')
        {{-- Mot de passe : un œil l'affiche en clair au besoin (demande du créateur, 2026-11-18). Le libellé du bouton ne
             change pas, son état est dit par aria-pressed ; le champ repasse masqué à l'envoi du formulaire. --}}
        <div x-data="{ visible: false }" x-init="$el.closest('form')?.addEventListener('submit', () => visible = false)"
             class="relative {{ $attributes->get('class') }}">
            <input id="{{ $idChamp }}" name="{{ $nom }}" type="password" x-bind:type="visible ? 'text' : 'password'"
                   @if ($erreurs->has($nom)) aria-invalid="true" @endif
                   @if ($decrit) aria-describedby="{{ $decrit }}" @endif
                   {{ $attributes->except('class')->merge(['class' => 'block min-h-12 w-full rounded-xl border bg-carte py-2.5 pr-14 pl-4 text-texte '.($erreurs->has($nom) ? 'border-erreur' : 'border-bordure-champ')]) }}>
            <button type="button" x-on:click="visible = ! visible" aria-controls="{{ $idChamp }}" aria-pressed="false"
                    x-bind:aria-pressed="visible ? 'true' : 'false'" aria-label="Afficher en clair : {{ $libelle }}"
                    class="absolute inset-y-0 right-0 flex w-12 items-center justify-center rounded-r-xl text-texte-2 hover:text-marque">
                <x-icone nom="eye" x-show="! visible" />
                <x-icone nom="eye-off" x-show="visible" x-cloak />
            </button>
        </div>
    @else
        <input id="{{ $idChamp }}" name="{{ $nom }}" type="{{ $type }}" value="{{ $ancienne }}"
               @if ($erreurs->has($nom)) aria-invalid="true" @endif
               @if ($decrit) aria-describedby="{{ $decrit }}" @endif
               {{ $attributes->merge(['class' => 'block min-h-12 w-full rounded-xl border bg-carte px-4 py-2.5 text-texte '.($erreurs->has($nom) ? 'border-erreur' : 'border-bordure-champ')]) }}>
    @endif
    @if ($aide && ! $erreurs->has($nom))
        <p id="{{ $idChamp }}-aide" class="text-sm text-texte-3">{{ $aide }}</p>
    @endif
    @if ($erreurs->has($nom))
        <p id="{{ $idChamp }}-erreur" class="flex items-start gap-1.5 text-sm font-semibold text-erreur">
            <x-icone nom="circle-alert" class="mt-0.5 size-4 shrink-0" /> {{ $erreurs->first($nom) }}
        </p>
    @endif
</div>
