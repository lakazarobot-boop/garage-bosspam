@props(['etape'])
<div {{ $attributes->merge(['class' => 'rounded-2xl border border-separateur bg-carte p-6 shadow-douce']) }}>
    <div class="flex items-start gap-4">
        <span class="flex size-12 shrink-0 items-center justify-center rounded-xl bg-attente-fond text-attente">
            <x-icone nom="construction" class="size-6" />
        </span>
        <div class="space-y-2">
            <p class="text-sm font-bold tracking-wide text-attente uppercase">En construction — étape {{ $etape }}</p>
            <div class="text-texte-2">{{ $slot }}</div>
        </div>
    </div>
</div>
