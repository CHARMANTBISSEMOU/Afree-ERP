<fieldset class="purchase-line" data-purchase-line>
    <legend>
        <span data-purchase-line-number>{{ $template ? 'Produit' : 'Produit '.($index + 1) }}</span>
        @if ($first) <small>(obligatoire)</small> @endif
    </legend>
    <div class="purchase-line-fields">
        <div class="purchase-line-product">
            <label for="purchase-article-{{ $index }}">Article</label>
            <select id="purchase-article-{{ $index }}" data-purchase-article name="lines[{{ $index }}][product_id]" @required($first)>
                <option value="">Choisir</option>
                @unless ($template)
                    @foreach ($products as $product)
                        <option value="{{ $product->id }}" @selected(($line['product_id'] ?? null) === $product->id)>{{ $product->sku }} — {{ $product->name }}</option>
                    @endforeach
                @endunless
            </select>
            @if ($canCreateProduct)
                <button type="button" class="secondary" data-purchase-create-article="purchase-article-{{ $index }}" aria-haspopup="dialog" hidden>Créer un article</button>
            @endif
        </div>
        <label>Quantité
            <input name="lines[{{ $index }}][ordered_qty]" type="text" inputmode="decimal" pattern="[0-9]+([.,][0-9]{1,3})?" maxlength="24" title="Un nombre positif avec trois décimales au maximum" value="{{ is_scalar($line['ordered_qty'] ?? null) ? $line['ordered_qty'] : '' }}" @required($first)>
        </label>
        <label>Prix négocié
            <input name="lines[{{ $index }}][negotiated_unit_price]" type="text" inputmode="decimal" pattern="[0-9]+([.,][0-9]{1,2})?" maxlength="24" title="Un nombre positif ou nul avec deux décimales au maximum" value="{{ is_scalar($line['negotiated_unit_price'] ?? null) ? $line['negotiated_unit_price'] : '' }}" @required($first)>
        </label>
        <label>Taxe (%)
            <input name="lines[{{ $index }}][tax_rate]" type="text" inputmode="decimal" pattern="[0-9]+([.,][0-9]{1,4})?" maxlength="16" title="Un nombre positif ou nul avec quatre décimales au maximum" value="{{ is_scalar($line['tax_rate'] ?? null) ? $line['tax_rate'] : '0' }}">
        </label>
    </div>
    @unless ($first)
        <button type="button" class="secondary purchase-line-remove" data-purchase-remove-line hidden>Retirer cette ligne</button>
    @endunless
</fieldset>
