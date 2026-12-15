<fieldset class="border rounded-3 p-3 mb-3 bg-white">
    <label class="form-label">Rechercher un article
        <input type="search" class="form-control" data-product-search autocomplete="off" placeholder="Nom, référence ou code-barres">
    </label>
    <small class="form-text text-muted d-block mb-2" data-product-status aria-live="polite">La liste affiche les articles actifs du Catalogue.</small>
    <label class="form-label">Article
        <select required name="lines[{{ $index }}][product_id]" class="form-select" data-product-select>
            <option value="">Choisissez un article</option>
            @foreach($products as $product)
                <option value="{{ $product->id }}" @selected(($line['product_id'] ?? '') === $product->id)>{{ $product->name }} ({{ $product->sku }}) · {{ ['stockable' => 'Produit stockable', 'consumable' => 'Consommable', 'service' => 'Service'][$product->type] ?? $product->type }}</option>
            @endforeach
        </select>
    </label>
    <label class="form-label">Quantité
        <input required inputmode="decimal" name="lines[{{ $index }}][quantity]" class="form-control" value="{{ is_scalar($line['quantity'] ?? null) ? $line['quantity'] : '1' }}">
    </label>
    <label class="form-label">Remise (%)
        <input inputmode="decimal" name="lines[{{ $index }}][discount_percent]" class="form-control" value="{{ is_scalar($line['discount_percent'] ?? null) ? $line['discount_percent'] : '0' }}">
    </label>
    <button class="btn btn-outline-secondary" type="button" data-remove-line>Retirer</button>
</fieldset>
