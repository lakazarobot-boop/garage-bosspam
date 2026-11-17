@php use App\Support\Format; @endphp
<x-layouts.garage titre="Avis">
    <div class="space-y-1">
        <h1 class="text-3xl font-extrabold">Avis</h1>
        <p class="text-texte-2">Ce qui s'est passé pour les rendez-vous et les demandes que vos droits vous laissent voir. Les nouveaux sont marqués.</p>
    </div>

    @if (! $personne->receives_emails)
        <p class="flex items-start gap-2 rounded-2xl border border-separateur bg-carte p-4 text-texte-2 shadow-douce"><x-icone nom="info" class="mt-0.5 shrink-0 text-texte-3" /> Le propriétaire a choisi que vous receviez ces avis dans la cloche seulement, sans courriel.</p>
    @else
    <form method="POST" action="{{ route('garage.avis.courriel') }}" class="flex flex-wrap items-center gap-3 rounded-2xl border border-separateur bg-carte p-4 shadow-douce">
        @csrf
        @method('PUT')
        <input type="hidden" name="notify_by_email" value="0">
        <label class="flex min-h-11 items-center gap-3">
            <input type="checkbox" name="notify_by_email" value="1" class="size-5 accent-marque" @checked($personne->notify_by_email)>
            <span class="font-semibold">Recevoir aussi ces avis par courriel</span>
        </label>
        <x-bouton type="submit" variante="secondaire" class="px-4">Enregistrer</x-bouton>
    </form>
    @endif

    @include('partials.liste-avis')
</x-layouts.garage>
