@extends('inventory::frame')
@section('inventory')
<div class="pagehead">
<div>
<h1>{{ $warehouse->name }}</h1>
<p>Code {{ $warehouse->code }} · {{ $warehouse->status === 'active' ? 'Actif' : 'Inactif' }}</p>
</div>
<div class="buttons">
@if($can('inventory.warehouse.manage'))
<a class="btn" href="{{ route('inventory.warehouses.edit', $warehouse->id) }}">Modifier</a>
@if($warehouse->status === 'active' && !$warehouse->is_default)
<form class="inventory-inline-form" method="post" action="{{ route('inventory.warehouses.default', $warehouse->id) }}">
@csrf
<button type="submit" class="secondary">Définir par défaut</button>
</form>
@endif
@endif
<a class="btn secondary" href="{{ route('inventory.warehouses.index') }}">Liste des entrepôts</a>
</div>
</div>

<div class="paper">
<dl class="inventory-facts">
<div><dt>Code</dt><dd>{{ $warehouse->code }}</dd></div>
<div><dt>Lieu</dt><dd>{{ $warehouse->location ?: 'Non renseigné' }}</dd></div>
<div><dt>Statut</dt><dd>{{ $warehouse->status === 'active' ? 'Actif' : 'Inactif' }}</dd></div>
<div><dt>Entrepôt par défaut</dt><dd>{{ $warehouse->is_default ? 'Oui' : 'Non' }}</dd></div>
<div><dt>Priorité de sélection</dt><dd>{{ $warehouse->selection_priority }}</dd></div>
<div><dt>Règle de sélection</dt><dd>{{ $warehouse->selection_notes ?: 'Standard' }}</dd></div>
</dl>
@if($warehouse->description)
<p>{{ $warehouse->description }}</p>
@endif
</div>

<div class="paper">
<h2>Niveaux de stock dans cet entrepôt</h2>
@if($levels->isEmpty())
<p class="muted">Aucun article enregistré dans cet entrepôt pour le moment.</p>
@else
<div class="document-list">
<table>
<thead>
<tr>
<th>SKU</th>
<th>Article</th>
<th>Unité</th>
<th>Physique</th>
<th>Réservée</th>
<th>Disponible</th>
<th>Seuil</th>
</tr>
</thead>
<tbody>
@foreach($levels as $level)
<tr>
<td>{{ $level['sku'] }}</td>
<td>{{ $level['product_name'] }} @if($level['archived'])<span class="inventory-badge muted">Archivé</span>@endif</td>
<td>{{ $level['unit_code'] }}</td>
<td>{{ $level['physical_display'] }}</td>
<td>{{ $level['reserved_display'] }}</td>
<td><strong>{{ $level['available_display'] }}</strong></td>
<td>{{ $level['threshold_display'] ?? '—' }}</td>
</tr>
@endforeach
</tbody>
</table>
</div>
@include('inventory::pagination', ['pager' => $levels])
@endif
</div>
@endsection
