@extends('inventory::frame')
@section('inventory')
@php($guided = isset($initialProduct))
<div class="pagehead">
<div>
<h1>{{ $guided ? 'Enregistrer le stock initial' : 'Enregistrer une entrée' }}</h1>
<p>{{ $guided ? 'Étape 2 sur 2 : saisissez la quantité déjà présente dans l’entrepôt. Si elle est nulle, ne créez pas d’entrée.'
    : 'Ajoutez une quantité reçue dans un entrepôt. Le stock disponible est mis à jour tout de suite.' }}</p>
</div>
<a class="btn secondary" href="{{ $catalogProductUrl ?? $receiptBackUrl ?? route('inventory.stock.index') }}">{{ $guided ? 'Revenir sans ajouter de stock' : 'Annuler' }}</a>
</div>
@unless($guided)
@include('inventory::movements.lookup')
@endunless
@if($guided && $warehouses === [])
<section class="paper" aria-labelledby="receipt-warehouse-needed">
<h2 id="receipt-warehouse-needed">Créez d’abord un entrepôt</h2>
<p>Le produit « {{ $initialProduct->name }} » est déjà enregistré. Il faut un endroit où comptabiliser sa quantité.</p>
@if($initialWarehouseUrl)
<a class="btn" href="{{ $initialWarehouseUrl }}">Créer un entrepôt et revenir à la saisie</a>
@else
<p>Demandez à la personne qui gère les entrepôts d’en activer un, puis revenez sur cette page.</p>
@endif
</section>
@elseif((!$guided && $products === []) || $warehouses === [])
<p class="paper">Il faut au moins un article stockable actif dans le Catalogue et un entrepôt actif avant d’enregistrer une entrée.</p>
@if($catalogCreateUrl ?? null)<p><a class="btn secondary" href="{{ $catalogCreateUrl }}">Créer un article dans le Catalogue</a></p>@endif
@else
<form class="paper" method="post" action="{{ route('inventory.movements.receipt.store') }}">
@csrf
<input type="hidden" name="idempotency_key" value="{{ $idempotencyKey }}">
@if($guided)
<input type="hidden" name="initial_product" value="{{ $initialProduct->id }}">
<input type="hidden" name="product_id" value="{{ $initialProduct->id }}">
<p><strong>Article :</strong> {{ $initialProduct->name }} · {{ $initialProduct->sku }}@if($initialUnit) · {{ $initialUnit }}@endif</p>
@endif
<div class="inventory-grid">
@unless($guided)
<label>Article *
<select name="product_id" required>
<option value="">Choisir…</option>
@foreach($products as $product)
<option value="{{ $product['id'] }}" @selected(($selectedProductId ?? old('product_id')) === $product['id'])>{{ $product['sku'] }} · {{ $product['name'] }} ({{ $product['unit_code'] }})</option>
@endforeach
</select>
</label>
@endunless
<label>Entrepôt *
<select name="warehouse_id" required>
@foreach($warehouses as $warehouse)
<option value="{{ $warehouse->id }}" @selected(old('warehouse_id') === $warehouse->id)>{{ $warehouse->code }} · {{ $warehouse->name }}</option>
@endforeach
</select>
</label>
<label>{{ $guided ? 'Quantité présente' : 'Quantité reçue' }} *
<input type="text" name="quantity" required inputmode="decimal" maxlength="20" value="{{ old('quantity') }}" placeholder="Ex. 100">
</label>
<label>Motif *
<input type="text" name="reason" required maxlength="255" value="{{ old('reason', $guided ? 'Stock initial' : 'Entrée manuelle') }}">
</label>
<label>Référence (facultatif)
<input type="text" name="source_reference" maxlength="120" value="{{ old('source_reference') }}" placeholder="Ex. BL-2026-014">
</label>
</div>
<div class="inventory-actions">
<button type="submit" class="btn">{{ $guided ? 'Confirmer le stock initial' : 'Enregistrer l’entrée' }}</button>
</div>
</form>
@endif
@endsection
