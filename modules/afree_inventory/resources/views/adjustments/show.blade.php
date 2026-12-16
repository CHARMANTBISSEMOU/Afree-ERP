@extends('inventory::frame')
@section('inventory')
@php($isDraft = $adjustment->status->value === 'draft')
<div class="pagehead">
<div>
<h1>Inventaire {{ $adjustment->reference }}</h1>
<p>{{ $warehouseName }} · @include('inventory::adjustments.status', ['status' => $adjustment->status])</p>
</div>
<div class="buttons">
@if($isDraft && $adjustment->lines->isNotEmpty() && $can('inventory.adjustment.validate'))
<form class="inventory-inline-form" method="post" action="{{ route('inventory.adjustments.validate', $adjustment->id) }}">
@csrf
<button type="submit" class="btn">Valider et ajuster le stock</button>
</form>
@endif
@if($isDraft && ($can('inventory.adjustment.create') || $can('inventory.adjustment.validate')))
<form class="inventory-inline-form" method="post" action="{{ route('inventory.adjustments.cancel', $adjustment->id) }}">
@csrf
<button type="submit" class="secondary">Annuler l'inventaire</button>
</form>
@endif
<a class="btn secondary" href="{{ route('inventory.adjustments.index') }}">Liste des inventaires</a>
</div>
</div>

<div class="paper">
<dl class="inventory-facts">
<div><dt>Motif</dt><dd>{{ $adjustment->reason }}</dd></div>
<div><dt>Ouvert le</dt><dd>{{ $adjustment->created_at?->format('d/m/Y H:i') }}</dd></div>
<div><dt>Validé le</dt><dd>{{ $adjustment->validated_at?->format('d/m/Y H:i') ?? '—' }}</dd></div>
<div><dt>Articles comptés</dt><dd>{{ $adjustment->lines->count() }}</dd></div>
</dl>
@if($adjustment->notes)
<p>{{ $adjustment->notes }}</p>
@endif
</div>

@if($isDraft && $can('inventory.adjustment.create'))
<form class="paper" method="post" action="{{ route('inventory.adjustments.csv.import', $adjustment->id) }}" enctype="multipart/form-data">
@csrf
<h2>Importer des comptages</h2>
<p>Utilisez une ligne par référence interne et sélectionnez le fichier CSV UTF-8 (500 lignes maximum). Les références déjà comptées dans ce brouillon sont mises à jour. Vérifiez les écarts avant de valider l’inventaire.</p>
<label>Fichier de comptage CSV <input type="file" name="csv" accept=".csv,text/csv" required></label>
<div class="inventory-actions">
<a class="btn secondary" href="{{ route('inventory.adjustments.csv.template') }}">Télécharger le modèle CSV</a>
<button type="submit" class="btn">Importer les comptages CSV</button>
</div>
</form>
<form class="paper" method="post" action="{{ route('inventory.adjustments.lines.store', $adjustment->id) }}">
@csrf
<h2>Saisir un comptage</h2>
<div class="inventory-grid">
<label>Article compté *
<select name="product_id" required>
<option value="">Choisir…</option>
@foreach($products as $product)
<option value="{{ $product['id'] }}" @selected(old('product_id') === $product['id'])>{{ $product['sku'] }} · {{ $product['name'] }} ({{ $product['unit_code'] }})</option>
@endforeach
</select>
</label>
<label>Quantité comptée
<input type="text" name="counted_qty" inputmode="decimal" maxlength="20" required value="{{ old('counted_qty') }}" placeholder="Ex. 8">
</label>
<label>Motif de l’écart (obligatoire s’il manque des articles)
<input type="text" name="reason" maxlength="255" value="{{ old('reason') }}" placeholder="Ex. casse, perte, erreur de saisie">
</label>
</div>
<div class="inventory-actions">
<button type="submit" class="btn">Enregistrer le comptage</button>
<span class="muted">Recompter un article corrige sa ligne. Le stock ne change qu’après validation.</span>
</div>
</form>
@endif

<div class="paper">
<h2>Lignes comptées</h2>
@if($adjustment->lines->isEmpty())
<p class="muted">Aucun article compté pour le moment.</p>
@else
<div class="document-list">
<table>
<thead>
<tr>
<th>Référence interne</th>
<th>Article</th>
<th>Théorique</th>
<th>Compté</th>
<th>Écart</th>
<th>Motif</th>
</tr>
</thead>
<tbody>
@foreach($adjustment->lines as $line)
@php($diff = (float) $line->difference_qty)
<tr>
<td>{{ $productInfo[$line->product_id]['sku'] }}</td>
<td>{{ $productInfo[$line->product_id]['name'] }}</td>
<td>{{ $line->expected_qty + 0 }}</td>
<td>{{ $line->counted_qty === null ? '—' : $line->counted_qty + 0 }}</td>
<td>
@if($diff > 0)<span class="inventory-badge ok">+{{ $line->difference_qty + 0 }}</span>
@elseif($diff < 0)<span class="inventory-badge low">{{ $line->difference_qty + 0 }}</span>
@else<span class="inventory-badge muted">0</span>@endif
</td>
<td>{{ $line->reason ?? '—' }}</td>
</tr>
@endforeach
</tbody>
</table>
</div>
@endif
</div>
@endsection
