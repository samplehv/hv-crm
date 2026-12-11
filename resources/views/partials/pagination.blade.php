@if ($paginator->hasPages())
<nav class="pagination" aria-label="Pages">
    @if ($paginator->onFirstPage())<span class="dis">‹</span>@else<a href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="Previous">‹</a>@endif
    <span class="cur">{{ $paginator->currentPage() }} / {{ $paginator->lastPage() }}</span>
    @if ($paginator->hasMorePages())<a href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="Next">›</a>@else<span class="dis">›</span>@endif
</nav>
@endif
