@extends('inventory::frame')
@section('inventory')
<div class="pagehead">
<div>
<h1>{{ __('inventory::inventory.stock.title') }}</h1>
<p>{{ __('inventory::inventory.stock.subtitle') }}</p>
</div>
<div class="inventory-actions">
<a class="btn secondary" href="{{ route('inventory.stock.export', $filters) }}">Exporter les stocks CSV</a>
<a class="btn secondary" href="{{ route('inventory.adjustments.index') }}">Inventaires et écarts</a>
@if($can('inventory.warehouse.manage'))
<a class="btn secondary" href="{{ route('inventory.warehouses.index') }}">Gérer les entrepôts</a>
@endif
</div>
</div>

<form class="paper" method="get" action="{{ route('inventory.stock.index') }}" role="search" aria-label="Filtrer les niveaux de stock">
<div class="inventory-grid">
<label>Article (nom, SKU ou code-barres)
<input type="search" name="q" maxlength="160" value="{{ $filters['q'] ?? '' }}" placeholder="Ex. CAH-0001 ou Cahier">
</label>
<label>Entrepôt
<select name="warehouse_id">
<option value="">Tous les entrepôts</option>
@foreach($warehouses as $warehouse)
<option value="{{ $warehouse->id }}" @selected(($filters['warehouse_id'] ?? '') === $warehouse->id)>{{ $warehouse->name }} ({{ $warehouse->code }})</option>
@endforeach
</select>
</label>
<label>État catalogue
<select name="state">
@foreach(['all' => 'Tous', 'active' => 'Actifs', 'archived' => 'Archivés'] as $key => $label)
<option value="{{ $key }}" @selected(($filters['state'] ?? 'all') === $key)>{{ $label }}</option>
@endforeach
</select>
</label>
<label>Trier par
<select name="sort">
@foreach(['product' => 'Article (A à Z)', 'warehouse' => 'Entrepôt', 'available_asc' => 'Disponible croissant', 'available_desc' => 'Disponible décroissant', 'physical_desc' => 'Physique décroissant'] as $key => $label)
<option value="{{ $key }}" @selected(($filters['sort'] ?? 'product') === $key)>{{ $label }}</option>
@endforeach
</select>
</label>
</div>
<label class="inventory-checkline">
<input type="checkbox" name="low_stock" value="1" @checked(!empty($filters['low_stock']))>
<span>Afficher uniquement les articles en stock bas</span>
</label>
<div class="inventory-actions">
<button type="submit" class="btn">Filtrer</button>
<a class="btn secondary" href="{{ route('inventory.stock.index') }}">Réinitialiser</a>
</div>
</form>

@if($can('inventory.warehouse.manage'))
<div class="paper">
<h2>Configurer un seuil d’alerte</h2>
@if(empty($activeWarehouses) || empty($productChoices))
<p class="muted">Créez au moins un entrepôt actif et un article stockable actif dans Catalogue pour définir un seuil d’alerte.</p>
@if($catalogCreateUrl ?? null)<a class="btn secondary" href="{{ $catalogCreateUrl }}">Créer un article dans le Catalogue</a>@endif
@else
<form method="post" action="{{ route('inventory.stock.threshold') }}">
@csrf
<div class="inventory-grid">
<label>Article stockable actif
<select name="product_id" required>
<option value="">Choisir un article…</option>
@foreach($productChoices as $choice)
<option value="{{ $choice['id'] }}" @selected(old('product_id') === $choice['id'])>{{ $choice['sku'] }} · {{ $choice['name'] }} ({{ $choice['unit_code'] }})</option>
@endforeach
</select>
</label>
<label>Entrepôt actif
<select name="warehouse_id" required>
@foreach($activeWarehouses as $warehouse)
<option value="{{ $warehouse->id }}" @selected(old('warehouse_id') === $warehouse->id || ($warehouse->isDefault && !old('warehouse_id')))>{{ $warehouse->name }} ({{ $warehouse->code }}){{ $warehouse->isDefault ? ' · Par défaut' : '' }}</option>
@endforeach
</select>
</label>
<label>Seuil d’alerte (vide pour retirer)
<input type="text" name="alert_threshold" inputmode="decimal" maxlength="20" value="{{ old('alert_threshold') }}" placeholder="Ex. 5">
</label>
</div>
<div class="inventory-actions">
<button type="submit" class="btn">Enregistrer le seuil</button>
</div>
</form>
@endif
</div>
@endif

<div class="paper">
@if($levels->isEmpty())
<div class="inventory-empty">
<h2>Aucun niveau de stock enregistré</h2>
<p class="muted">Les niveaux apparaissent dès qu’un article stockable est suivi dans un entrepôt ou qu’un seuil d’alerte est configuré.</p>
</div>
@else
<div class="document-list">
<table>
<thead>
<tr>
<th>Image</th>
<th>SKU</th>
<th>Article</th>
<th>Entrepôt</th>
<th>Unité</th>
<th>Physique</th>
<th>Réservée</th>
<th>Disponible</th>
<th>Attendue</th>
<th title="Disponible + attendu">Prévisionnel</th>
<th title="Sorties moyennes par jour sur les 30 derniers jours">Conso./jour</th>
<th title="Nombre de jours avant d’épuiser le prévisionnel au rythme actuel">Couverture</th>
<th>Seuil d’alerte</th>
<th>Indicateur</th>
</tr>
</thead>
<tbody>
@php($expectedMissing = false)
@foreach($levels as $level)
@php($expectedMissing = $expectedMissing || !$level['forecast_includes_expected'])
<tr>
<td>@include('inventory::partials.product-image', ['url' => $catalog->imageUrl($level['product_id']), 'name' => $level['product_name']])</td>
<td>{{ $level['sku'] }}</td>
<td>
@php($catalogueUrl = $canReadCatalogue ? $catalog->productUrl($level['product_id']) : null)
@if($catalogueUrl)<a href="{{ $catalogueUrl }}">{{ $level['product_name'] }}</a>@else{{ $level['product_name'] }}@endif
@if($level['archived'])
<span class="inventory-badge muted">Archivé</span>
@endif
</td>
<td><a href="{{ route('inventory.warehouses.show', $level['warehouse_id']) }}">{{ $level['warehouse_name'] }}</a></td>
<td>{{ $level['unit_code'] }}</td>
<td>{{ $level['physical_display'] }}</td>
<td>{{ $level['reserved_display'] }}</td>
<td><strong>{{ $level['available_display'] }}</strong></td>
<td>{{ $level['expected_display'] ?? __('inventory::inventory.stock.not_provided') }}</td>
<td><strong>{{ $level['forecast_display'] }}</strong>@unless($level['forecast_includes_expected']) <span class="muted" title="Réceptions attendues non prises en compte">*</span>@endunless</td>
<td>{{ $level['daily_usage_display'] ?? '—' }}</td>
<td>
@if($level['coverage_days'] === null)
<span class="muted">—</span>
@elseif($level['coverage_days'] < 7)
<span class="inventory-badge low">{{ $level['coverage_days'] }} j</span>
@else
{{ $level['coverage_days'] }} j
@endif
</td>
<td>{{ $level['threshold_display'] ?? '—' }}</td>
<td>
@if($level['low_stock'])
<span class="inventory-badge low">{{ __('inventory::inventory.stock.low_stock') }}</span>
@elseif($level['threshold_display'] !== null)
<span class="inventory-badge ok">{{ __('inventory::inventory.stock.ok_stock') }}</span>
@else
<span class="muted">—</span>
@endif
</td>
</tr>
@endforeach
</tbody>
</table>
</div>
@if($expectedMissing)
<p class="muted">* Réceptions attendues non prises en compte : aucun module ne les fournit encore (commandes fournisseurs). Le prévisionnel est alors égal au disponible.</p>
@endif
@include('inventory::pagination', ['pager' => $levels])
@endif
</div>
@endsection
