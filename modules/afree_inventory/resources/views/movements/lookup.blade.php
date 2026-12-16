{{-- Recherche rapide d'un article dans le Catalogue par code-barres (lecteur USB) ou SKU. --}}
<form class="paper" method="get" action="{{ url()->current() }}" role="search" aria-label="Trouver un article par code">
<div class="inventory-grid">
<label>Code-barres ou SKU
<input type="search" name="code" maxlength="80" value="{{ $lookup['code'] ?? '' }}" placeholder="Scannez ou tapez le code" autocomplete="off">
</label>
<div class="inventory-actions">
<button type="submit" class="btn secondary">Trouver l’article</button>
@if($catalogCreateUrl ?? null)
<a href="{{ $catalogCreateUrl }}">Article absent ? Le créer dans le Catalogue</a>
@endif
</div>
</div>
@if(($lookup['status'] ?? null) === 'found')
<p class="inventory-notice" role="status">Article trouvé dans le Catalogue : {{ $lookup['product']['sku'] }} · {{ $lookup['product']['name'] }}. Il est présélectionné ci-dessous.</p>
@elseif(($lookup['status'] ?? null) === 'not_stockable')
<p class="inventory-alert-banner" role="status">{{ $lookup['product']['sku'] }} · {{ $lookup['product']['name'] }} existe dans le Catalogue mais n’est pas un article stockable (c’est un service).</p>
@elseif(($lookup['status'] ?? null) === 'missing')
<p class="inventory-alert-banner" role="status">Aucun article actif ne porte le code « {{ $lookup['code'] }} » dans le Catalogue.
@if($catalogCreateUrl ?? null)
<a class="btn" href="{{ $catalogCreateUrl }}">Créer l’article dans le Catalogue</a>
@else
Demandez à une personne autorisée (permission « catalog.product.create ») de le créer.
@endif
</p>
@endif
</form>
