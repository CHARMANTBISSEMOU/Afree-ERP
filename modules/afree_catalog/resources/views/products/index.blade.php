@extends('catalog::frame')
@section('catalog')
<div class="pagehead">
<div>
<h1>{{ $section === 'services' ? 'Services' : 'Produits' }}</h1>
<p>{{ $section === 'services' ? 'Retrouvez les prestations que vous proposez.' : 'Retrouvez vos articles par nom, référence interne ou code-barres.' }}</p>
</div>
<div class="catalog-actions">
<a class="btn secondary" href="{{ route('catalog.'.$section.'.csv.export') }}">Exporter CSV</a>
@if($can('product.create') && $can('price.update'))
<a class="btn secondary" href="{{ route('catalog.'.$section.'.csv.index') }}">Importer CSV</a>
@endif
@if($can('product.create'))
<a class="btn" href="{{ route('catalog.'.$section.'.create') }}">{{ $section === 'services' ? 'Nouveau service' : 'Nouveau produit' }}</a>
@endif
</div>
</div>
<style>
.catalog-search-main {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto auto auto;
    align-items: end;
    gap: .75rem;
}
.catalog-search-filters {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 10rem), 1fr));
    gap: .75rem;
    margin-top: .85rem;
}
.catalog-search label { margin: 0; }
.catalog-search .btn { white-space: nowrap; }
@media (max-width: 600px) {
    .catalog-search-main { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    .catalog-search-main label { grid-column: 1 / -1; }
    .catalog-search-main .btn { text-align: center; }
    .catalog-search-filters { grid-template-columns: 1fr; }
}
@media (max-width: 420px) {
    .catalog-search-main { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .catalog-search-main > a { grid-column: 1 / -1; }
}
</style>
<form class="paper catalog-search" method="get" action="{{ route('catalog.'.$section.'.index') }}" role="search" aria-label="Recherche dans le catalogue">
<div class="catalog-search-main">
<label>{{ $section === 'services' ? 'Rechercher un service' : 'Rechercher un produit' }}
<input type="hidden" name="barcode" data-catalog-exact-barcode disabled>
<input id="catalog-search-input" type="search" name="q" maxlength="160" value="{{ $filters['q'] ?? $filters['barcode'] ?? '' }}" placeholder="{{ $section === 'services' ? 'Livraison, référence ou code-barres' : 'Cahier A4, référence ou code-barres' }}">
</label>
@include('catalog::scanner', ['target'=>'catalog-search-input'])
<button type="submit" class="btn">Rechercher</button>
<a class="btn secondary" href="{{ route('catalog.'.$section.'.index') }}">Réinitialiser</a>
</div>
<div class="catalog-search-filters">
<label>Catégorie <select name="category"><option value="">Toutes</option>
@foreach($categories as $category)<option value="{{ $category->id }}" @selected(($filters['category'] ?? '') === $category->id)>{{ $category->name }}</option>@endforeach
</select></label>
@if($section === 'products')
<label>Type <select name="type"><option value="">Tous</option>
@foreach(Arr::except($types, ['service']) as $key=>$label)<option value="{{ $key }}" @selected(($filters['type'] ?? '') === $key)>{{ $label }}</option>@endforeach
</select></label>
@endif
<label>État <select name="state">
@foreach(['active'=>'Actifs','archived'=>'Archivés','all'=>'Tous'] as $key=>$label)
<option value="{{ $key }}" @selected(($filters['state'] ?? 'active') === $key)>{{ $label }}</option>
@endforeach
</select></label>
<label>Trier par <select name="sort">
@foreach(['name'=>'Libellé (A à Z)','sku'=>'Référence interne','recent'=>'Ajouts récents','price_asc'=>'Prix croissant par devise','price_desc'=>'Prix décroissant par devise'] as $key=>$label)
<option value="{{ $key }}" @selected(($filters['sort'] ?? 'name') === $key)>{{ $label }}</option>
@endforeach
</select></label>
</div>
</form>
<div class="paper">
@if($items->isEmpty())
<div class="catalog-empty">
@php($searchApplied = request()->filled('q') || request()->filled('barcode') || request()->filled('category') || request()->filled('type') || request()->input('state', 'active') !== 'active')
<h2>{{ $searchApplied ? 'Aucun résultat pour cette recherche' : ($section === 'services' ? 'Aucun service actif pour le moment' : 'Aucun produit actif pour le moment') }}</h2>
<p>{{ $searchApplied ? 'Essayez un autre mot-clé ou modifiez les filtres.' : 'Ajoutez une fiche pour commencer, ou changez l’état pour consulter les articles archivés.' }}</p>
@if($can('product.create') && !$searchApplied)
<a class="btn" href="{{ route('catalog.'.$section.'.create') }}">{{ $section === 'services' ? 'Créer un premier service' : 'Créer un premier produit' }}</a>
@endif
</div>
@else
<div class="document-list">
<table><thead><tr><th>Libellé</th><th>Référence interne</th><th>Type</th><th>Catégorie</th><th>Unité</th><th>Prix normal HT</th><th>Taxe</th><th>État</th></tr></thead><tbody>
@php($categoryNames = $categories->pluck('name', 'id'))
@foreach($items as $item)
<tr><td><a href="{{ route('catalog.products.show', $item->id) }}">{{ $item->name }}</a></td>
<td>{{ $item->sku }}</td><td>{{ $types[$item->type] }}</td>
<td>{{ $categoryNames->get($item->category_id, '—') }}</td><td>{{ $units->get($item->unit_id, '—') }}</td>
<td>{{ $item->standard_price }} {{ $item->currency }}</td>
@php($lineTax = $taxes->get($item->tax_rate_id))
<td>{{ $lineTax ? $lineTax->name : '—' }}</td>
<td>{{ $item->archived_at ? 'Archivé' : 'Actif' }}</td></tr>
@endforeach
</tbody></table>
</div>
@include('catalog::pagination', ['pager'=>$items])
@endif
</div>
@endsection
