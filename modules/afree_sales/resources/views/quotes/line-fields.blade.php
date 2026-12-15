<fieldset class="border p-2 mb-2">
    <label class="form-label">Article
        <select required name="lines[{{ $index }}][product_id]" class="form-select">
            <option value="">Choisissez un article</option>
            @foreach($products as $product)
                <option value="{{ $product->id }}" @selected(($line['product_id'] ?? '') === $product->id)>{{ $product->name }} ({{ $product->sku }})</option>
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
