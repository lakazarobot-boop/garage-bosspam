{{-- Messages de retour après une action : succès (vert) ou erreur (rouge), toujours avec une icône. --}}
@if (session('statut'))
    <p role="status" class="flex items-start gap-2 rounded-xl bg-succes-fond px-4 py-3 font-semibold text-confirme">
        <x-icone nom="circle-check" class="mt-0.5 shrink-0" /> <span>{{ session('statut') }}</span>
    </p>
@endif
@if (session('erreur'))
    <p role="alert" class="flex items-start gap-2 rounded-xl bg-erreur-fond px-4 py-3 font-semibold text-refuse">
        <x-icone nom="circle-alert" class="mt-0.5 shrink-0" /> <span>{{ session('erreur') }}</span>
    </p>
@endif
