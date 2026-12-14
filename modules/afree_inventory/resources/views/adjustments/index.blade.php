@extends('inventory::frame')
@section('inventory')
<div class="pagehead">
<div>
<h1>{{ __('inventory::inventory.adjustments.title') }}</h1>
<p>{{ __('inventory::inventory.adjustments.subtitle') }}</p>
</div>
@if($can('inventory.adjustment.create'))
<a class="btn" href="{{ route('inventory.adjustments.create') }}">Nouvel inventaire</a>
@endif
</div>

<form class="paper" method="get" action="{{ route('inventory.adjustments.index') }}" role="search" aria-label="Filtrer les inventaires">
<div class="inventory-grid">
<label>Statut
<select name="status">
@foreach(['all' => 'Tous', 'draft' => 'Brouillons', 'validated' => 'Validés', 'cancelled' => 'Annulés'] as $key => $label)
<option value="{{ $key }}" @selected(($filters['status'] ?? 'all') === $key)>{{ $label }}</option>
@endforeach
</select>
</label>
<label>Entrepôt
<select name="warehouse_id">
<option value="">Tous</option>
@foreach($warehouseNames as $id => $name)
<option value="{{ $id }}" @selected(($filters['warehouse_id'] ?? '') === $id)>{{ $name }}</option>
@endforeach
</select>
</label>
</div>
<div class="inventory-actions">
<button type="submit" class="btn">Filtrer</button>
<a class="btn secondary" href="{{ route('inventory.adjustments.index') }}">Réinitialiser</a>
</div>
</form>

<div class="paper">
@if($adjustments->isEmpty())
<div class="inventory-empty">
<h2>Aucun inventaire</h2>
<p class="muted">Ouvrez un inventaire pour saisir le comptage physique d'un entrepôt.</p>
</div>
@else
<div class="document-list">
<table>
<thead>
<tr>
<th>Référence</th>
<th>Date</th>
<th>Entrepôt</th>
<th>Motif</th>
<th>Lignes</th>
<th>Statut</th>
</tr>
</thead>
<tbody>
@foreach($adjustments as $adjustment)
<tr>
<td><a href="{{ route('inventory.adjustments.show', $adjustment->id) }}"><strong>{{ $adjustment->reference }}</strong></a></td>
<td>{{ $adjustment->created_at?->format('d/m/Y H:i') }}</td>
<td>{{ $warehouseNames[$adjustment->warehouse_id] ?? '—' }}</td>
<td>{{ $adjustment->reason }}</td>
<td>{{ $adjustment->lines_count }}</td>
<td>@include('inventory::adjustments.status', ['status' => $adjustment->status])</td>
</tr>
@endforeach
</tbody>
</table>
</div>
@include('inventory::pagination', ['pager' => $adjustments])
@endif
</div>
@endsection
