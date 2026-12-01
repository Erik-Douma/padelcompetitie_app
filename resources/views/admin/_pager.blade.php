@if ($p->hasPages())
    <nav class="pagination" aria-label="Pagina's">
        @if ($p->previousPageUrl())<a class="btn btn--small" href="{{ $p->previousPageUrl() }}">← Nieuwer</a>@endif
        @if ($p->nextPageUrl())<a class="btn btn--small" href="{{ $p->nextPageUrl() }}">Ouder →</a>@endif
    </nav>
@endif
