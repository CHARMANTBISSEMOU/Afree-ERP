@php($value = fn ($field) => is_scalar($rule[$field] ?? null) ? $rule[$field] : '')
<fieldset>
    <legend>Règle {{ is_int($index) ? $index + 1 : '' }}</legend>
    <div class="price-grid">
        @if($record)
            <p>Article <strong>{{ $products->get($record->product_id)?->name }}</strong></p>
        @else
            <label>Article
                <select name="rules[{{ $index }}][product_id]" required>
                    <option value="">Choisir un produit ou un service</option>
                    @foreach($products->whereNull('archived_at') as $product)
                        <option value="{{ $product->id }}" @selected($value('product_id') === $product->id)>
                            {{ $product->name }} · {{ $product->sku }} · {{ $product->currency }}
                        </option>
                    @endforeach
                </select>
            </label>
        @endif
        <label>Quantité minimale
            <input name="rules[{{ $index }}][min_qty]" inputmode="decimal" value="{{ $value('min_qty') }}" required>
        </label>
        <label>Prix net unitaire HT
            <input name="rules[{{ $index }}][unit_price]" inputmode="decimal" value="{{ $value('unit_price') }}"
                aria-label="Prix net unitaire HT dans la devise de l’article" required>
        </label>
        <label>Client concerné
            <select disabled>
                <option>{{ $record?->customer_id === null ? 'Tous les clients' : 'Client ciblé (conservé)' }}</option>
            </select>
        </label>
        <label>Date de début
            <input name="rules[{{ $index }}][starts_on]" type="date" value="{{ $value('starts_on') }}">
        </label>
        <label>Date de fin
            <input name="rules[{{ $index }}][ends_on]" type="date" value="{{ $value('ends_on') }}">
        </label>
    </div>
    @unless($record)
        <button type="button" class="price-remove" data-remove-price-rule hidden>Retirer cette règle</button>
    @endunless
</fieldset>
