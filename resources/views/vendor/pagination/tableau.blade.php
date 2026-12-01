{{-- Pagination des listes (serveur), même modèle que la pagination des tableaux (js/pagination-tableaux.js) :
     « 11–20 sur 57 » à gauche ; ‹ 1 … 4 5 6 … 12 › à droite. --}}
@if ($paginator->hasPages())
    @php
        $page = $paginator->currentPage();
        $pages = $paginator->lastPage();
    @endphp
    <nav class="tableau-pagination" aria-label="{{ __('Pagination Navigation') }}">
        <p class="tableau-pagination-resume">{{ $paginator->firstItem() }}–{{ $paginator->lastItem() }} sur {{ $paginator->total() }}</p>
        <div class="tableau-pagination-pages">
            @if ($paginator->onFirstPage())
                <span class="tableau-pagination-bouton is-desactive" aria-disabled="true" aria-label="Page précédente">‹</span>
            @else
                <a class="tableau-pagination-bouton" href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="Page précédente">‹</a>
            @endif

            @php $ellipse = false; @endphp
            @for ($p = 1; $p <= $pages; $p++)
                {{-- Pages éloignées condensées, comme dans les tableaux : 1 … 4 5 6 … 12 --}}
                @if ($pages > 7 && $p !== 1 && $p !== $pages && abs($p - $page) > 1)
                    @if (! $ellipse)<span class="tableau-pagination-ellipse">…</span>@endif
                    @php $ellipse = true; @endphp
                    @continue
                @endif
                @php $ellipse = false; @endphp
                @if ($p === $page)
                    <span class="tableau-pagination-bouton is-active" aria-current="page" aria-label="Page {{ $p }}">{{ $p }}</span>
                @else
                    <a class="tableau-pagination-bouton" href="{{ $paginator->url($p) }}" aria-label="Page {{ $p }}">{{ $p }}</a>
                @endif
            @endfor

            @if ($paginator->hasMorePages())
                <a class="tableau-pagination-bouton" href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="Page suivante">›</a>
            @else
                <span class="tableau-pagination-bouton is-desactive" aria-disabled="true" aria-label="Page suivante">›</span>
            @endif
        </div>
    </nav>
@endif
