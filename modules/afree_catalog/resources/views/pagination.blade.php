@if($pager->hasPages())
<nav class="tools" aria-label="Pagination">
@if($pager->previousPageUrl())<a href="{{ $pager->previousPageUrl() }}">Précédent</a>@endif
<span>Page {{ $pager->currentPage() }} sur {{ $pager->lastPage() }}</span>
@if($pager->nextPageUrl())<a href="{{ $pager->nextPageUrl() }}">Suivant</a>@endif
</nav>
@endif
