{{-- Logo actuel du garage, gardé tel quel (D13). Son image a un fond noir : on la présente dans un
     cartouche noir arrondi, pour qu'elle paraisse voulue sur un site clair (charte § 3.1). --}}
@props(['taille' => 'h-11'])
<span {{ $attributes->merge(['class' => 'inline-flex shrink-0 items-center rounded-xl bg-logo-fond px-2 py-1 shadow-douce']) }}>
    <img src="{{ asset('images/logo-bosspam.webp') }}" alt="Boss PAM inc. — Électricité, mécanique générale" class="{{ $taille }} w-auto max-w-none" width="553" height="240">
</span>
