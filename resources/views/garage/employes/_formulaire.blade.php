@php
    use App\Enums\Permission;
    $coches = old('droits', $employe->exists ? array_map(fn ($p) => $p->value, $employe->droitsCoches()) : []);
@endphp
<div class="space-y-8">
    <fieldset class="space-y-5 rounded-2xl border border-separateur bg-carte p-6 shadow-douce">
        <legend class="sr-only">Identité</legend>
        <h2 class="flex items-center gap-2 text-lg font-bold"><x-icone nom="user-round" class="text-marque" /> L'employé</h2>
        <x-champ nom="name" libelle="Prénom et nom" :valeur="$employe->name" autocomplete="off" required />
        <x-champ nom="email" libelle="Courriel" type="email" :valeur="$employe->email" autocomplete="off" required
                 :aide="$employe->exists ? 'Il se connecte avec ce courriel.' : 'L\'invitation part à cette adresse ; le lien est valide 7 jours.'" />
        <label class="flex min-h-11 items-start gap-3">
            <input type="hidden" name="receives_emails" value="0">
            <input type="checkbox" name="receives_emails" value="1" class="mt-1 size-5 accent-marque" @checked(old('receives_emails', $employe->receives_emails ?? true))>
            <span><span class="block font-semibold">Recevoir les avis par courriel</span>
                <span class="block text-texte-2">Nouvelles demandes, rendez-vous à valider… selon ses droits. Décoché : la cloche seulement, quoi qu'il choisisse de son côté.</span></span>
        </label>
    </fieldset>

    <fieldset class="space-y-4 rounded-2xl border border-separateur bg-carte p-6 shadow-douce" aria-describedby="aide-droits">
        <legend class="sr-only">Ses droits</legend>
        <h2 class="flex items-center gap-2 text-lg font-bold"><x-icone nom="badge-check" class="text-marque" /> Ses droits</h2>
        <p id="aide-droits" class="text-texte-2">Cochez ce qu'il peut faire. Ce qui n'est pas coché lui est fermé, même s'il tape l'adresse de la page.</p>
        @error('droits.*')
            <p class="flex items-start gap-1.5 text-sm font-semibold text-erreur"><x-icone nom="circle-alert" class="mt-0.5 size-4" /> {{ $message }}</p>
        @enderror
        <div class="grid gap-3 sm:grid-cols-2">
            @foreach (Permission::cases() as $permission)
                <label class="flex items-start gap-3 rounded-xl border border-separateur p-4 has-[:checked]:border-marque has-[:checked]:bg-pastille">
                    <input type="checkbox" name="droits[]" value="{{ $permission->value }}" class="mt-1 size-5 shrink-0 accent-marque" @checked(in_array($permission->value, $coches, true))>
                    <span><span class="block font-bold">{{ $permission->libelle() }}</span>
                        <span class="block text-texte-2">{{ $permission->description() }}</span></span>
                </label>
            @endforeach
        </div>
        <p class="flex items-start gap-2 text-texte-2"><x-icone nom="lock" class="mt-0.5 shrink-0 text-texte-3" /> La gestion de l'équipe et le journal d'activité restent réservés au propriétaire.</p>
    </fieldset>
</div>
