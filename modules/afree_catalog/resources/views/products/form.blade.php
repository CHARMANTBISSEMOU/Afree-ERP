@extends('catalog::frame')
@section('catalog')
<div class="pagehead">
<div>
<h1>{{ $product ? 'Modifier '.$product->name : ($defaultType === 'service' ? 'Nouveau service' : 'Nouveau produit') }}</h1>
<p>{{ !$product && $defaultType === 'stockable'
    ? 'Commencez par le nom et l’unité du produit. Vous pourrez renseigner la quantité en stock après avoir enregistré la fiche.'
    : 'Renseignez les champs obligatoires de cette fiche. Un astérisque signale un champ à remplir.' }}</p>
</div>
</div>

<form id="catalog-item-form" method="post" enctype="multipart/form-data" action="{{ $product ? route('catalog.products.update', $product->id) : route('catalog.products.store') }}">
@csrf
@if($product) @method('PATCH') @endif
<section class="paper" aria-labelledby="catalog-identity">
<h2 id="catalog-identity">Identification</h2>
<div class="catalog-grid">
<label>Nom de l’article <span aria-hidden="true" style="color:#9b2340">*</span> <input name="name" required placeholder="Ex. Cahier A4" maxlength="160" value="{{ old('name', $product->name ?? '') }}"></label>
<label>Type <select name="type">
@foreach($types as $key=>$label)<option value="{{ $key }}" @selected(old('type', $product->type ?? $defaultType) === $key)>{{ $label }}</option>@endforeach
</select></label>
<label>Référence interne
<input name="sku" @required($product !== null) maxlength="80" value="{{ old('sku', $product->sku ?? '') }}" aria-describedby="catalog-reference-help">
<small id="catalog-reference-help" class="catalog-help">{{ $product ? 'Cette référence est unique dans votre entreprise.' : 'Laissez vide pour attribuer le prochain numéro de la catégorie à l’enregistrement.' }}</small>
</label>
<div>
<div class="catalog-field-row">
<label>Code-barres <input id="catalog-create-barcode" name="barcode" maxlength="80" value="{{ old('barcode', $product->barcode ?? '') }}" aria-describedby="catalog-barcode-help"></label>
@include('catalog::scanner', ['target'=>'catalog-create-barcode'])
</div>
<small id="catalog-barcode-help" class="catalog-help">Facultatif. Scannez avec la caméra, saisissez le code ou utilisez un lecteur USB. Les zéros initiaux sont conservés.</small>
</div>
</div>
<label>Description <textarea name="description" maxlength="10000">{{ old('description', $product->description ?? '') }}</textarea></label>
<fieldset class="catalog-picture-field">
<legend>Photo de l’article (facultative)</legend>
@if($hasImage)
<img class="catalog-picture" src="{{ route('catalog.products.image', $product->id) }}" alt="Photo actuelle de {{ $product->name }}">
<label><input type="checkbox" name="remove_image" value="1"> Retirer la photo actuelle</label>
@endif
<label>{{ $hasImage ? 'Remplacer la photo' : 'Ajouter une photo' }}
<input type="file" name="article_image" accept="image/jpeg,image/png,image/webp" aria-describedby="catalog-picture-help"></label>
<small id="catalog-picture-help" class="catalog-help">JPG, PNG ou WebP, 1 Mo maximum.</small>
</fieldset>
</section>

<section class="paper" aria-labelledby="catalog-classification">
<h2 id="catalog-classification">Classement et unité</h2>
<div class="catalog-grid">
<div class="catalog-field-row">
@include('catalog::select', ['label'=>'Catégorie','field'=>'category_id','options'=>$categories,'current'=>$product->category_id ?? null,'optional'=>true,'emptyLabel'=>'Aucune'])
@if($can('category.manage'))<button class="secondary" type="button" data-add-reference="categories" aria-label="Ajouter une catégorie">Ajouter</button>@endif
</div>
<div class="catalog-field-row">
@include('catalog::select', ['label'=>'Unité (obligatoire)','field'=>'unit_id','options'=>$units,'current'=>$product->unit_id ?? null,'optional'=>false])
@if($can('unit.manage'))<button class="secondary" type="button" data-add-reference="units">Ajouter une unité</button>@endif
</div>
</div>
@if($units->isEmpty())
<p class="catalog-help">L’unité est requise. {{ $can('unit.manage') ? 'Vous pouvez en ajouter une ici.' : 'Demandez une unité à un administrateur du catalogue.' }}</p>
@endif
</section>

@if($can('price.update'))
<section class="paper" aria-labelledby="catalog-pricing">
<h2 id="catalog-pricing">Prix normal</h2>
<p class="catalog-help">Ce montant par unité s’applique lorsqu’aucun tarif spécial ne correspond à la vente.</p>
<div class="catalog-grid">
<label>Prix normal HT <span aria-hidden="true" style="color:#9b2340">*</span> <input name="standard_price" inputmode="decimal" required value="{{ old('standard_price', $product->standard_price ?? '0.00') }}"></label>
<label>Devise <span aria-hidden="true" style="color:#9b2340">*</span> <input name="currency" maxlength="3" required value="{{ old('currency', $product->currency ?? 'XAF') }}"></label>
<div class="catalog-field-row">
@include('catalog::select', ['label'=>'Taxe','field'=>'tax_rate_id','options'=>$taxRates,'current'=>$product->tax_rate_id ?? null,'optional'=>true,'emptyLabel'=>'Aucune'])
@if($can('taxrate.manage'))<button class="secondary" type="button" data-add-reference="tax-rates" aria-label="Ajouter une taxe">Ajouter</button>@endif
</div>
@if($can('cost.read'))
<label>Coût d’achat <input name="purchase_cost" inputmode="decimal" value="{{ old('purchase_cost', $product->purchase_cost ?? '') }}"></label>
@endif
</div>
</section>
@endif
<div class="catalog-actions">
<button type="submit">Enregistrer</button>
<a class="btn secondary" href="{{ $product ? route('catalog.products.show', $product->id) : route($defaultType === 'service' ? 'catalog.services.index' : 'catalog.products.index') }}">Annuler</a>
</div>
<p id="catalog-reference-notice" role="status"></p>
</form>
@include('catalog::inline-reference')
@endsection
