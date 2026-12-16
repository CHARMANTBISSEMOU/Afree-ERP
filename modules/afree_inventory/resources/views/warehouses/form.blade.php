@extends('inventory::frame')
@section('inventory')
<div class="pagehead">
<div>
<h1>{{ $warehouse ? 'Modifier l’entrepôt' : 'Nouvel entrepôt' }}</h1>
<p>{{ isset($initialProduct)
    ? 'Indiquez où se trouve le stock de « '.$initialProduct->name.' ». Vous reviendrez ensuite à la saisie de la quantité.'
    : 'Définissez l’identification, le lieu, le statut et la règle de sélection de l’entrepôt.' }}</p>
</div>
<a class="btn secondary" href="{{ isset($initialProduct)
    ? route('inventory.movements.receipt.create', ['initial_product'=>$initialProduct->id])
    : ($warehouse ? route('inventory.warehouses.show', $warehouse->id) : route('inventory.warehouses.index')) }}">Annuler</a>
</div>

<form class="paper" method="post" action="{{ $warehouse ? route('inventory.warehouses.update', $warehouse->id) : route('inventory.warehouses.store') }}">
@csrf
@if(isset($initialProduct))
<input type="hidden" name="initial_product" value="{{ $initialProduct->id }}">
@endif
@if($warehouse) @method('PATCH') @endif
<div class="inventory-grid">
<label>Code *
<input type="text" name="code" required maxlength="40" value="{{ old('code', $warehouse->code ?? '') }}" placeholder="Ex. PRINCIPAL">
</label>
<label>Nom *
<input type="text" name="name" required maxlength="120" value="{{ old('name', $warehouse->name ?? '') }}" placeholder="Ex. Entrepôt principal">
</label>
<label>Lieu / adresse
<input type="text" name="location" maxlength="255" value="{{ old('location', $warehouse->location ?? '') }}" placeholder="Ex. Magasin central, Zone A">
</label>
<label>Statut *
<select name="status" required>
<option value="active" @selected(old('status', $warehouse->status ?? 'active') === 'active')>Actif</option>
@unless(isset($initialProduct))
<option value="inactive" @selected(old('status', $warehouse->status ?? 'active') === 'inactive')>Inactif</option>
@endunless
</select>
</label>
<label>Priorité de sélection
<input type="number" name="selection_priority" min="1" max="9999" value="{{ old('selection_priority', $warehouse->selection_priority ?? 100) }}">
</label>
<label>Règle de sélection (précision)
<input type="text" name="selection_notes" maxlength="255" value="{{ old('selection_notes', $warehouse->selection_notes ?? '') }}" placeholder="Ex. Entrepôt prioritaire pour les ventes comptoir">
</label>
</div>
<label>Description
<textarea name="description" maxlength="2000">{{ old('description', $warehouse->description ?? '') }}</textarea>
</label>
<label class="inventory-checkline">
<input type="checkbox" name="is_default" value="1" @checked((bool) old('is_default', $warehouse->is_default ?? false))>
<span>Entrepôt par défaut pour l’entreprise active</span>
</label>
<div class="inventory-actions">
<button type="submit" class="btn">{{ $warehouse ? 'Enregistrer les modifications' : 'Créer l’entrepôt' }}</button>
</div>
</form>
@endsection
