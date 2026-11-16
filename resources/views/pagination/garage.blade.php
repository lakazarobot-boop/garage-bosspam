{{-- Pagination en français, aux couleurs de la charte (la palette par défaut de Tailwind est désactivée). --}}
@if ($paginator->hasPages())
    <nav role="navigation" aria-label="Pages" class="flex items-center justify-between gap-3">
        @if ($paginator->onFirstPage())
            <span class="inline-flex min-h-11 items-center gap-2 rounded-xl px-4 font-semibold text-texte-3" aria-disabled="true">Précédente</span>
        @else
            <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="inline-flex min-h-11 items-center gap-2 rounded-xl border border-separateur bg-carte px-4 font-semibold text-marque hover:bg-pastille">Précédente</a>
        @endif

        <p class="text-texte-2">Page {{ $paginator->currentPage() }} sur {{ $paginator->lastPage() }}</p>

        @if ($paginator->hasMorePages())
            <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="inline-flex min-h-11 items-center gap-2 rounded-xl border border-separateur bg-carte px-4 font-semibold text-marque hover:bg-pastille">Suivante</a>
        @else
            <span class="inline-flex min-h-11 items-center gap-2 rounded-xl px-4 font-semibold text-texte-3" aria-disabled="true">Suivante</span>
        @endif
    </nav>
@endif
