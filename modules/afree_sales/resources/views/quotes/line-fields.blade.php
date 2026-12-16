<fieldset class="quote-line">
    <legend>Article <span data-line-position></span></legend>
    <div class="quote-line-fields">
        <div class="quote-line-product">
            <label>Rechercher un article
                <input type="search" data-product-search autocomplete="off" placeholder="Nom, référence ou code-barres">
            </label>
            <label>Article du catalogue
                <select required name="lines[{{ $index }}][product_id]" data-product-select>
                    <option value="">Choisissez un article</option>
                    @foreach($products as $product)
                        <option value="{{ $product->id }}" @selected(($line['product_id'] ?? '') === $product->id)>{{ $product->name }} ({{ $product->sku }}) · {{ ['stockable' => 'Produit stockable', 'consumable' => 'Consommable', 'service' => 'Service'][$product->type] ?? $product->type }}</option>
                    @endforeach
                </select>
            </label>
            <small class="quote-hint" data-product-status aria-live="polite">La liste affiche les articles actifs du Catalogue.</small>
        </div>
        <label>Quantité
            <input required inputmode="decimal" name="lines[{{ $index }}][quantity]" value="{{ is_scalar($line['quantity'] ?? null) ? $line['quantity'] : '1' }}">
        </label>
        <label>Prix unitaire HT
            <input inputmode="decimal" name="lines[{{ $index }}][unit_price]" data-unit-price aria-describedby="quote-price-hint" placeholder="Tarif du catalogue" value="{{ is_scalar($line['unit_price'] ?? null) ? $line['unit_price'] : '' }}">
        </label>
        <label>Remise (%)
            <input inputmode="decimal" name="lines[{{ $index }}][discount_percent]" value="{{ is_scalar($line['discount_percent'] ?? null) ? $line['discount_percent'] : '0' }}">
        </label>
    </div>
    <div class="quote-actions">
        <button class="secondary" type="button" data-remove-line>Retirer cet article</button>
    </div>
</fieldset>
