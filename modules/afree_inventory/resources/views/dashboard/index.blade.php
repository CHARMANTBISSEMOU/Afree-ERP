@extends('inventory::frame')
@section('inventory')
<div class="pagehead">
<div>
<h1>Tableau de bord du stock</h1>
<p>Vue d’ensemble : quantités par type d’article et valeur de chaque dépôt, au prix du Catalogue (HT).</p>
</div>
@if($catalogCreateUrl ?? null)
<a class="btn secondary" href="{{ $catalogCreateUrl }}">Créer un article dans le Catalogue</a>
@endif
</div>

@php($t = $summary['totals'])
<dl class="inventory-kpis" aria-label="Indicateurs clés">
<div><dt>Valeur totale du stock</dt><dd>{{ $t['value_display'] }}</dd></div>
<div><dt>Articles suivis</dt><dd>{{ $t['products'] }}</dd></div>
<div><dt>Dépôts</dt><dd>{{ $t['warehouses'] }}</dd></div>
<div><dt>Lignes en stock bas</dt><dd>@if($t['low_stock_lines'] > 0)<a href="{{ route('inventory.stock.index', ['low_stock' => 1]) }}">{{ $t['low_stock_lines'] }}</a>@else 0 @endif</dd></div>
<div><dt>Lignes en rupture</dt><dd>{{ $t['out_of_stock_lines'] }}</dd></div>
</dl>
@if($t['unpriced_products'] > 0)
<p class="inventory-alert-banner" role="status">{{ $t['unpriced_products'] }} article(s) en stock sans prix actif dans le Catalogue : ils comptent pour 0 FCFA dans la valeur.</p>
@endif

@if($summary['by_warehouse'] === [])
<div class="paper inventory-empty">
<h2>Aucun stock pour l’instant</h2>
<p class="muted">Enregistrez une entrée de stock pour voir apparaître les chiffres.</p>
@if($canMoveStock ?? false)<a class="btn" href="{{ route('inventory.movements.receipt.create') }}">Enregistrer une entrée</a>@endif
</div>
@else
<div class="paper">
<h2>Quantités par type d’article</h2>
<div class="document-list">
<table>
<thead><tr><th>Type</th><th>Articles</th><th>Quantité physique</th><th>Disponible</th><th>Valeur</th><th>Stock bas</th></tr></thead>
<tbody>
@foreach($summary['by_type'] as $row)
<tr>
<td><strong>{{ $row['label'] }}</strong></td>
<td>{{ $row['products'] }}</td>
<td>{{ $row['physical_display'] }}</td>
<td>{{ $row['available_display'] }}</td>
<td>{{ $row['value_display'] }}</td>
<td>@if($row['low_stock_lines'] > 0)<span class="inventory-badge low">{{ $row['low_stock_lines'] }}</span>@else<span class="inventory-badge ok">0</span>@endif</td>
</tr>
@endforeach
</tbody>
</table>
</div>
<p class="muted">Les quantités additionnent des unités différentes (pièces, kg…) : elles donnent un ordre de grandeur par type.</p>
</div>

<div class="paper">
<h2>Valeur de l’état des dépôts (FCFA)</h2>
<div class="document-list">
<table>
<thead><tr><th>Dépôt</th><th>Articles en stock</th><th>Quantité physique</th><th>Valeur</th><th>Part</th><th>Stock bas</th><th>Rupture</th></tr></thead>
<tbody>
@foreach($summary['by_warehouse'] as $row)
<tr>
<td><a href="{{ route('inventory.warehouses.show', $row['id']) }}">{{ $row['code'] }} · {{ $row['name'] }}</a>@if($row['status'] !== 'active') <span class="inventory-badge muted">Inactif</span>@endif</td>
<td>{{ $row['products'] }}</td>
<td>{{ $row['physical_display'] }}</td>
<td><strong>{{ $row['value_display'] }}</strong></td>
<td><div class="inventory-bar" title="{{ $row['share_percent'] }} %"><span style="width: {{ $row['share_percent'] }}%"></span></div> {{ $row['share_percent'] }} %</td>
<td>{{ $row['low_stock_lines'] }}</td>
<td>{{ $row['out_of_stock_lines'] }}</td>
</tr>
@endforeach
</tbody>
<tfoot><tr><th>Total</th><td></td><td></td><th>{{ $t['value_display'] }}</th><td>100 %</td><td>{{ $t['low_stock_lines'] }}</td><td>{{ $t['out_of_stock_lines'] }}</td></tr></tfoot>
</table>
</div>
</div>

@if($summary['top_products'] !== [])
<div class="paper">
<h2>Articles qui pèsent le plus</h2>
<div class="document-list">
<table>
<thead><tr><th>Image</th><th>Article</th><th>Type</th><th>Quantité</th><th>Prix unitaire HT</th><th>Valeur</th></tr></thead>
<tbody>
@foreach($summary['top_products'] as $p)
<tr>
<td>@include('inventory::partials.product-image', ['url' => $p['image_url'], 'name' => $p['name']])</td>
<td>@if($p['product_page_url'])<a href="{{ $p['product_page_url'] }}">{{ $p['sku'] }} · {{ $p['name'] }}</a>@else{{ $p['sku'] }} · {{ $p['name'] }}@endif</td>
<td>{{ $p['type_label'] }}</td>
<td>{{ $p['quantity_display'] }}</td>
<td>{{ $p['unit_price_display'] ?? '—' }}</td>
<td><strong>{{ $p['value_display'] }}</strong></td>
</tr>
@endforeach
</tbody>
</table>
</div>
</div>
@endif
@endif
@endsection
