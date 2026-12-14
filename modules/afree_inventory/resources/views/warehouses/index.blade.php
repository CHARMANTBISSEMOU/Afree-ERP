@extends('inventory::frame')
@section('inventory')
<div class="pagehead">
<div>
<h1>{{ __('inventory::inventory.warehouses.title') }}</h1>
<p>{{ __('inventory::inventory.warehouses.subtitle') }}</p>
</div>
@if($can('inventory.warehouse.manage'))
<a class="btn" href="{{ route('inventory.warehouses.create') }}">Nouvel entrepôt</a>
@endif
</div>

<form class="paper" method="get" action="{{ route('inventory.warehouses.index') }}" role="search" aria-label="Filtrer les entrepôts">
<div class="inventory-grid">
<label>Rechercher (code, nom ou lieu)
<input type="search" name="q" maxlength="120" value="{{ $filters['q'] ?? '' }}" placeholder="Ex. PRINCIPAL ou Magasin">
</label>
<label>Statut
<select name="status">
@foreach(['all' => 'Tous', 'active' => 'Actifs', 'inactive' => 'Inactifs'] as $key => $label)
<option value="{{ $key }}" @selected(($filters['status'] ?? 'all') === $key)>{{ $label }}</option>
@endforeach
</select>
</label>
</div>
<div class="inventory-actions">
<button type="submit" class="btn">Filtrer</button>
<a class="btn secondary" href="{{ route('inventory.warehouses.index') }}">Réinitialiser</a>
</div>
</form>

<div class="paper">
@if($warehouses->isEmpty())
<div class="inventory-empty">
<h2>Aucun entrepôt configuré</h2>
<p class="muted">Ajoutez un entrepôt principal pour suivre vos niveaux de stock.</p>
@if($can('inventory.warehouse.manage'))
<a class="btn" href="{{ route('inventory.warehouses.create') }}">Créer un premier entrepôt</a>
@endif
</div>
@else
<div class="document-list">
<table>
<thead>
<tr>
<th>Code</th>
<th>Nom</th>
<th>Lieu</th>
<th>Statut</th>
<th>Règle de sélection</th>
<th>Actions</th>
</tr>
</thead>
<tbody>
@foreach($warehouses as $warehouse)
<tr>
<td>{{ $warehouse->code }}</td>
<td><a href="{{ route('inventory.warehouses.show', $warehouse->id) }}"><strong>{{ $warehouse->name }}</strong></a></td>
<td>{{ $warehouse->location ?: '—' }}</td>
<td>
@if($warehouse->status === 'active')
<span class="inventory-badge ok">{{ __('inventory::inventory.warehouses.status_active') }}</span>
@else
<span class="inventory-badge muted">{{ __('inventory::inventory.warehouses.status_inactive') }}</span>
@endif
</td>
<td>
@if($warehouse->is_default)
<span class="inventory-badge">Par défaut</span>
@endif
Priorité {{ $warehouse->selection_priority }}
@if($warehouse->selection_notes) · {{ $warehouse->selection_notes }} @endif
</td>
<td>
<a href="{{ route('inventory.warehouses.show', $warehouse->id) }}">Ouvrir</a>
@if($can('inventory.warehouse.manage'))
 · <a href="{{ route('inventory.warehouses.edit', $warehouse->id) }}">Modifier</a>
@if($warehouse->status === 'active' && !$warehouse->is_default)
<form class="inventory-inline-form" method="post" action="{{ route('inventory.warehouses.default', $warehouse->id) }}">
@csrf
<button type="submit" class="secondary">Définir par défaut</button>
</form>
@endif
@endif
</td>
</tr>
@endforeach
</tbody>
</table>
</div>
@include('inventory::pagination', ['pager' => $warehouses])
@endif
</div>
@endsection
