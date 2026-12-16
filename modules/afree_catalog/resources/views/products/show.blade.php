@extends('catalog::frame')
@section('catalog')
<div class="pagehead">
<div>
<h1>{{ $product->name }}</h1>
<p><strong>{{ $product->sku }}</strong> · {{ $types[$product->type] }} · {{ $product->archived_at ? 'Archivé' : 'Actif' }}</p>
</div>
<div class="buttons">
@if($stockUrl)<a class="btn secondary" href="{{ $stockUrl }}">Voir les stocks de cet article</a>@endif
@if(!$product->archived_at && $can('product.update'))
<a class="btn" href="{{ route('catalog.products.edit', $product->id) }}">Modifier</a>
@endif
@if(!$product->archived_at && $can('product.archive'))
<form method="post" action="{{ route('catalog.products.archive', $product->id) }}">
@csrf
<button type="submit" class="secondary">Archiver</button>
</form>
@endif
</div>
</div>
@if($justCreated)
<section class="paper" aria-labelledby="catalog-next-step">
<h2 id="catalog-next-step">{{ $product->type === 'service' ? 'Service enregistré' : 'Produit enregistré' }}</h2>
@if($initialStockUrl)
<p>Vous en avez déjà en rayon ou en réserve ? Saisissez la quantité réellement présente. Aucun stock n’a encore été ajouté par ce formulaire.</p>
<a class="btn" href="{{ $initialStockUrl }}">Enregistrer le stock initial</a>
@elseif($product->type === 'service')
<p>Un service n’a pas de stock à renseigner.</p>
@else
<p>La fiche est prête. L’enregistrement du produit n’ajoute aucune quantité au stock.</p>
@endif
</section>
@endif
@if($product->archived_at)
<p class="catalog-notice">Cette fiche reste consultable dans l’historique.</p>
@endif
<section class="paper" aria-labelledby="catalog-overview">
<h2 id="catalog-overview">Informations</h2>
@if($hasImage)
<img class="catalog-picture" src="{{ route('catalog.products.image', $product->id) }}" alt="Photo de {{ $product->name }}">
@endif
<dl class="catalog-facts">
<div><dt>Référence interne</dt><dd>{{ $product->sku }}</dd></div>
<div><dt>Catégorie</dt><dd>{{ $categories->firstWhere('id', $product->category_id)?->name ?? 'Aucune' }}</dd></div>
<div><dt>Unité</dt><dd>{{ $units->firstWhere('id', $product->unit_id)?->name ?? '—' }}</dd></div>
<div><dt>Code-barres</dt><dd>{{ $product->barcode ?? '—' }}</dd></div>
</dl>
@if($product->description)<p>{{ $product->description }}</p>@endif
</section>
<section class="paper" aria-labelledby="catalog-normal-price">
<h2 id="catalog-normal-price">Prix normal</h2>
<dl class="catalog-facts">
<div><dt>Prix HT par unité</dt><dd>{{ $product->standard_price }} {{ $product->currency }}</dd></div>
<div><dt>Taxe</dt><dd>{{ $taxRates->firstWhere('id', $product->tax_rate_id)?->name ?? 'Aucune' }}</dd></div>
@if($can('cost.read'))<div><dt>Coût d’achat</dt><dd>{{ isset($product->purchase_cost) ? $product->purchase_cost.' '.$product->currency : '—' }}</dd></div>@endif
</dl>
</section>
@if($price)
<section class="paper" aria-labelledby="catalog-estimate">
<h2 id="catalog-estimate">Prix pour une vente</h2>
<form method="get">
<div class="catalog-grid">
<label>Quantité <input name="qty" value="{{ request('qty', '1') }}" inputmode="decimal" required></label>
<label>Date <input name="date" type="date" value="{{ request('date', now()->toDateString()) }}" required></label>
</div>
@if(is_string(request('customer')))<input type="hidden" name="customer" value="{{ request('customer') }}">@endif
<div class="catalog-actions"><button type="submit">Calculer</button></div>
</form>
<p>
@if($price->source === 'standard')
Le prix normal s’applique à cette quantité et à cette date.
@else
Le tarif spécial <strong>{{ $priceLists->firstWhere('id', $price->priceListId)?->name ?? 'de la liste de prix' }}</strong> s’applique à cette vente.
@endif
</p>
<dl class="catalog-facts">
<div><dt>HT par unité</dt><dd>{{ $price->unitPriceExclTax }} {{ $price->currency }}</dd></div>
<div><dt>Taxe ({{ $price->taxRate }} %)</dt><dd>{{ $price->unitTax }} {{ $price->currency }}</dd></div>
<div><dt>TTC par unité</dt><dd>{{ $price->unitPriceInclTax }} {{ $price->currency }}</dd></div>
</dl>
@if($can('price.update'))
<div class="catalog-actions"><a class="btn secondary" href="{{ route('catalog.special-prices.index', ['product'=>$product->id]) }}">Définir un tarif spécial</a></div>
@endif
</section>
@endif
@endsection
