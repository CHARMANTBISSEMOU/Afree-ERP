@extends('inventory::frame')
@section('inventory')
<div class="pagehead">
<div>
<h1>Transférer entre entrepôts</h1>
<p>Déplacez une quantité d’un entrepôt vers un autre. La sortie et l’entrée sont enregistrées ensemble : si l’une échoue, rien n’est enregistré.</p>
</div>
<a class="btn secondary" href="{{ route('inventory.movements.index') }}">Annuler</a>
</div>
@include('inventory::movements.lookup')
@if($products === [] || count($warehouses) < 2)
<p class="paper">Il faut au moins un article stockable actif dans le Catalogue et deux entrepôts actifs pour faire un transfert.</p>
@if($catalogCreateUrl ?? null)<p><a class="btn secondary" href="{{ $catalogCreateUrl }}">Créer un article dans le Catalogue</a></p>@endif
@else
<form class="paper" method="post" action="{{ route('inventory.movements.transfer.store') }}">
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
<label>Depuis l’entrepôt *
<select name="warehouse_id" required>
@foreach($warehouses as $warehouse)
<option value="{{ $warehouse->id }}" @selected(old('warehouse_id') === $warehouse->id)>{{ $warehouse->code }} · {{ $warehouse->name }}</option>
@endforeach
</select>
</label>
<label>Vers l’entrepôt *
<select name="to_warehouse_id" required>
<option value="">Choisir…</option>
@foreach($warehouses as $warehouse)
<option value="{{ $warehouse->id }}" @selected(old('to_warehouse_id') === $warehouse->id)>{{ $warehouse->code }} · {{ $warehouse->name }}</option>
@endforeach
</select>
</label>
<label>Quantité à transférer *
<input type="text" name="quantity" required inputmode="decimal" maxlength="20" value="{{ old('quantity') }}" placeholder="Ex. 10">
</label>
<label>Motif *
<input type="text" name="reason" required maxlength="255" value="{{ old('reason', 'Rééquilibrage entre entrepôts') }}">
</label>
<label>Référence (facultatif)
<input type="text" name="source_reference" maxlength="120" value="{{ old('source_reference') }}" placeholder="Ex. TR-2026-001">
</label>
</div>
<div class="inventory-actions">
<button type="submit" class="btn">Enregistrer le transfert</button>
</div>
</form>
@endif
@endsection
