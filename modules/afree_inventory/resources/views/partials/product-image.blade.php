{{-- Vignette de l'article, servie par le Catalogue (route catalog.products.image). Sans image : case vide. --}}
@if($url ?? null)
<img class="inventory-thumb" src="{{ $url }}" alt="{{ $name ?? '' }}" loading="lazy" width="40" height="40" onerror="this.style.visibility='hidden'">
@else
<span class="inventory-thumb" aria-hidden="true" style="display:inline-block"></span>
@endif
