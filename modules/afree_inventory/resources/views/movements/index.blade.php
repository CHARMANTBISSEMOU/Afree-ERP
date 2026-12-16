
@extends('inventory::frame')
@section('inventory')
<div class="pagehead">
<div>
<h1>Historique des mouvements</h1>
<p>Toutes les entrées, sorties, transferts et ajustements. Un mouvement validé n’est jamais modifié ni supprimé.</p>
</div>
@if(($canMoveStock ?? false) && \Illuminate\Support\Facades\Route::has('inventory.movements.transfer.create'))
<a class="btn" href="{{ route('inventory.movements.transfer.create') }}">Nouveau transfert</a>
@endif
</div>
@if (!empty($filters['movement_id']))
<div class="paper" role="status">Affichage d’un mouvement précis. Effacez les filtres pour retrouver tout l’historique.</div>
@endif
<form class="paper" method="get" action="{{ route('inventory.movements.index') }}" role="search" aria-label="Filtrer les mouvements">
<div class="inventory-grid">
<label>Article
<select name="product_id">
<option value="">Tous</option>
@foreach($products as $product)
<option value="{{ $product['id'] }}" @selected(($filters['product_id'] ?? '') === $product['id'])>{{ $product['sku'] }} · {{ $product['name'] }}</option>
@endforeach
</select>
</label>
<label>Entrepôt
<select name="warehouse_id">
<option value="">Tous</option>
@foreach($warehouses as $warehouse)
<option value="{{ $warehouse->id }}" @selected(($filters['warehouse_id'] ?? '') === $warehouse->id)>{{ $warehouse->code }} · {{ $warehouse->name }}</option>
@endforeach
</select>
</label>
<label>Type
<select name="type">
<option value="">Tous</option>
@foreach($typeLabels as $type => $label)
<option value="{{ $type }}" @selected(($filters['type'] ?? '') === $type)>{{ $label }}</option>
@endforeach
</select>
</label>
<label>Du
<input type="date" name="from" value="{{ $filters['from'] ?? '' }}">
</label>
<label>Au
<input type="date" name="to" value="{{ $filters['to'] ?? '' }}">
</label>
</div>
<div class="inventory-actions">
<button type="submit" class="btn">Filtrer</button>
<a href="{{ route('inventory.movements.index') }}">Effacer les filtres</a>
</div>
</form>
<div class="paper">
@if($rows === [])
<div class="inventory-empty">
<h2>Aucun mouvement</h2>
<p class="muted">Aucun mouvement ne correspond à ces filtres.</p>
</div>
@else
<div class="document-list">
<table>
<thead>
<tr>
<th>Date</th>
<th>Type</th>
<th>Article</th>
<th>Entrepôt</th>
<th>Quantité</th>
<th>Motif</th>
<th>Référence</th>
</tr>
</thead>
<tbody>
@foreach($rows as $row)
<tr>
<td>{{ $row['date'] }}</td>
<td><span class="inventory-badge {{ $row['incoming'] ? 'ok' : 'low' }}">{{ $row['type_label'] }}</span></td>
<td>{{ $row['product'] }}</td>
<td>{{ $row['warehouse'] }}</td>
<td><strong>{{ $row['quantity'] }}</strong></td>
<td>{{ $row['reason'] }}</td>
<td>{{ $row['source_reference'] ?? '—' }}</td>
</tr>
@endforeach
</tbody>
</table>
</div>
@include('inventory::pagination', ['pager' => $movements])
@endif
</div>
@endsection

