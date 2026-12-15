@extends('inventory::frame')
@section('inventory')
<div class="pagehead">
<div>
<h1>Enregistrer une sortie</h1>
<p>Retirez une quantité d’un entrepôt (casse, usage interne, don…). La sortie est refusée si le stock disponible (physique − réservé) ne suffit pas.</p>
</div>
<a class="btn secondary" href="{{ route('inventory.stock.index') }}">Annuler</a>
</div>
@include('inventory::movements.lookup')
@if($products === [] || $warehouses === [])
<p class="paper">Il faut au moins un article stockable actif dans le Catalogue et un entrepôt actif avant d’enregistrer une sortie.</p>
@if($catalogCreateUrl ?? null)<p><a class="btn secondary" href="{{ $catalogCreateUrl }}">Créer un article dans le Catalogue</a></p>@endif
@else
<form class="paper" method="post" action="{{ route('inventory.movements.issue.store') }}">
@csrf
<input type="hidden" name="idempotency_key" value="{{ $idempotencyKey }}">
<div class="inventory-grid">
<label>Article *
<select name="product_id" required>
<option value="">Choisir…</option>
@foreach($products as $product)
<option value="{{ $product['id'] }}" @selected(($selectedProductId ?? old('product_id')) === $product['id'])>{{ $product['sku'] }} · {{ $product['name'] }} ({{ $product['unit_code'] }})</option>
@endforeach
</select>
</label>
<label>Entrepôt *
<select name="warehouse_id" required>
@foreach($warehouses as $warehouse)
<option value="{{ $warehouse->id }}" @selected(old('warehouse_id') === $warehouse->id)>{{ $warehouse->code }} · {{ $warehouse->name }}</option>
@endforeach
</select>
</label>
<label>Quantité sortie *
<input type="text" name="quantity" required inputmode="decimal" maxlength="20" value="{{ old('quantity') }}" placeholder="Ex. 5">
</label>
<label>Motif *
<input type="text" name="reason" required maxlength="255" value="{{ old('reason', 'Sortie manuelle') }}">
</label>
<label>Référence (facultatif)
<input type="text" name="source_reference" maxlength="120" value="{{ old('source_reference') }}" placeholder="Ex. BS-2026-003">
</label>
</div>
<div class="inventory-actions">
<button type="submit" class="btn">Enregistrer la sortie</button>
</div>
</form>
@endif
@endsection
