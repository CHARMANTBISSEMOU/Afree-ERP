@extends('inventory::frame')
@section('inventory')
<div class="pagehead">
<div>
<h1>Enregistrer une entrée</h1>
<p>Ajoutez une quantité reçue dans un entrepôt. Le stock disponible est mis à jour tout de suite.</p>
</div>
<a class="btn secondary" href="{{ route('inventory.stock.index') }}">Annuler</a>
</div>
@include('inventory::movements.lookup')
@if($products === [] || $warehouses === [])
<p class="paper">Il faut au moins un article stockable actif dans le Catalogue et un entrepôt actif avant d’enregistrer une entrée.</p>
@if($catalogCreateUrl ?? null)<p><a class="btn secondary" href="{{ $catalogCreateUrl }}">Créer un article dans le Catalogue</a></p>@endif
@else
<form class="paper" method="post" action="{{ route('inventory.movements.receipt.store') }}">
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
<label>Quantité reçue *
<input type="text" name="quantity" required inputmode="decimal" maxlength="20" value="{{ old('quantity') }}" placeholder="Ex. 100">
</label>
<label>Motif *
<input type="text" name="reason" required maxlength="255" value="{{ old('reason', 'Entrée manuelle') }}">
</label>
<label>Référence (facultatif)
<input type="text" name="source_reference" maxlength="120" value="{{ old('source_reference') }}" placeholder="Ex. BL-2026-014">
</label>
</div>
<div class="inventory-actions">
<button type="submit" class="btn">Enregistrer l’entrée</button>
</div>
</form>
@endif
@endsection
