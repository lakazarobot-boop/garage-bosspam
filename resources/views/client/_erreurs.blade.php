{{-- Résumé des erreurs d'un formulaire de l'espace client (sac nommé) : aucun refus ne reste muet. --}}
@if ($sac->any())
    <div role="alert" class="space-y-1 rounded-xl bg-erreur-fond px-4 py-3 text-refuse">
        <p class="flex items-start gap-2 font-bold"><x-icone nom="circle-alert" class="mt-0.5 shrink-0" /> Rien n'a été enregistré :</p>
        <ul class="list-disc space-y-0.5 pl-12">
            @foreach ($sac->all() as $message)
                <li>{{ $message }}</li>
            @endforeach
        </ul>
    </div>
@endif
