@extends('inventory::frame')
@section('inventory')
<div class="pagehead">
<div>
<h1>Alertes de stock</h1>
<p>Une notification est créée dès qu’un article passe sous son seuil d’alerte. En dessous, la situation actuelle : les articles dont le disponible (physique − réservé) est au seuil ou en dessous.</p>
</div>
@if($reorderUrl)
<a class="btn" href="{{ $reorderUrl }}">Voir les suggestions de réapprovisionnement</a>
@endif
</div>

<div class="paper">
<div class="pagehead">
<h2>Notifications</h2>
@if(collect($notifications)->contains('open', true))
<form method="post" action="{{ route('inventory.alerts.acknowledge_all') }}" class="inventory-inline-form">
@csrf
<button type="submit" class="btn secondary">Tout marquer comme vu</button>
</form>
@endif
</div>
@if($notifications === [])
<p class="muted">Aucune notification pour l’instant. Une notification apparaît ici dès qu’un article passe sous son seuil d’alerte.</p>
@else
<div class="document-list">
<table>
<thead>
<tr>
<th>Date</th>
<th>Article</th>
<th>Entrepôt</th>
<th>Disponible à ce moment</th>
<th>Seuil</th>
<th>État</th>
</tr>
</thead>
<tbody>
@foreach($notifications as $notification)
<tr>
<td>{{ $notification['date'] }}</td>
<td>@if($notification['open'])<strong>{{ $notification['product'] }}</strong>@else{{ $notification['product'] }}@endif</td>
<td>{{ $notification['warehouse'] }}</td>
<td>{{ $notification['available'] }}</td>
<td>{{ $notification['threshold'] }}</td>
<td>
@if($notification['open'])
<form method="post" action="{{ route('inventory.alerts.acknowledge', $notification['id']) }}" class="inventory-inline-form">
@csrf
<span class="inventory-badge low">Nouvelle</span>
<button type="submit" class="btn secondary">Marquer comme vue</button>
</form>
@else
<span class="inventory-badge muted">Vue</span>
@endif
</td>
</tr>
@endforeach
</tbody>
</table>
</div>
@endif
</div>

<h2>Situation actuelle</h2>
<form class="paper" method="get" action="{{ route('inventory.alerts.index') }}" aria-label="Filtrer les alertes">
<div class="inventory-grid">
<label>Entrepôt
<select name="warehouse_id">
<option value="">Tous</option>
@foreach($warehouses as $warehouse)
<option value="{{ $warehouse->id }}" @selected(($filters['warehouse_id'] ?? '') === $warehouse->id)>{{ $warehouse->code }} · {{ $warehouse->name }}</option>
@endforeach
</select>
</label>
</div>
<div class="inventory-actions">
<button type="submit" class="btn">Filtrer</button>
<a href="{{ route('inventory.alerts.index') }}">Effacer le filtre</a>
</div>
</form>

<div class="paper">
@if($levels->total() === 0)
<div class="inventory-empty">
<h2>Aucun article sous le seuil</h2>
<p class="muted">Tous les articles qui ont un seuil sont au-dessus. Le seuil se règle dans « Stock disponible ».</p>
</div>
@else
<div class="document-list">
<table>
<thead>
<tr>
<th>Article</th>
<th>Entrepôt</th>
<th>Disponible</th>
<th>Seuil</th>
<th>Manque</th>
<th>État</th>
@if($canMove)<th>Actions</th>@endif
</tr>
</thead>
<tbody>
@foreach($levels as $level)
<tr>
<td><strong>{{ $level['sku'] }}</strong> · {{ $level['product_name'] }}</td>
<td>{{ $level['warehouse_code'] }} · {{ $level['warehouse_name'] }}</td>
<td>{{ $level['available_display'] }} {{ $level['unit_code'] }}</td>
<td>{{ $level['threshold_display'] }}</td>
<td><strong>{{ $level['missing_display'] }}</strong></td>
<td>
@if($level['out_of_stock'])
<span class="inventory-badge low">Rupture</span>
@else
<span class="inventory-badge low">Sous le seuil</span>
@endif
</td>
@if($canMove)
<td>
<a href="{{ route('inventory.movements.receipt.create') }}">Entrée</a> ·
<a href="{{ route('inventory.movements.transfer.create') }}">Transfert</a>
</td>
@endif
</tr>
@endforeach
</tbody>
</table>
</div>
@include('inventory::pagination', ['pager' => $levels])
@endif
</div>
@endsection
