@if($pager->hasPages())
<nav class="tools" aria-label="Pagination">
@if($pager->onFirstPage())<span class="muted">Précédent</span>@else<a href="{{ $pager->previousPageUrl() }}">Précédent</a>@endif
<span>Page {{ $pager->currentPage() }} sur {{ $pager->lastPage() }}</span>
@if($pager->hasMorePages())<a href="{{ $pager->nextPageUrl() }}">Suivant</a>@else<span class="muted">Suivant</span>@endif
</nav>
@endif
