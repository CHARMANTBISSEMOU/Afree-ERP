@extends('inventory::frame')
@section('inventory')
<div class="pagehead">
<div>
<h1>Nouvel inventaire</h1>
<p>Choisissez l'entrepôt à compter et indiquez le motif de l'inventaire.</p>
</div>
<a class="btn secondary" href="{{ route('inventory.adjustments.index') }}">Retour à la liste</a>
</div>

@if(empty($warehouses))
<div class="paper inventory-empty">
<h2>Aucun entrepôt actif</h2>
<p class="muted">Créez d'abord un entrepôt actif dans l'onglet Entrepôts.</p>
</div>
@else
<form class="paper" method="post" action="{{ route('inventory.adjustments.store') }}">
@csrf
<div class="inventory-grid">
<label>Entrepôt
<select name="warehouse_id" required>
@foreach($warehouses as $warehouse)
<option value="{{ $warehouse->id }}" @selected(old('warehouse_id', $warehouses[0]->id) === $warehouse->id)>{{ $warehouse->code }} · {{ $warehouse->name }}</option>
@endforeach
</select>
</label>
<label>Motif
<input type="text" name="reason" maxlength="255" required value="{{ old('reason') }}" placeholder="Ex. Inventaire de fin d'année">
</label>
</div>
<label>Notes (facultatif)
<textarea name="notes" maxlength="2000">{{ old('notes') }}</textarea>
</label>
<div class="inventory-actions">
<button type="submit" class="btn">Ouvrir l'inventaire</button>
</div>
</form>
@endif
@endsection
