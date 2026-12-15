@php
    /** @var list<array<string, mixed>>  */
    /** @var list<array<string, mixed>>  */
    /** @var string  */
@endphp
<section class="afree-purchase-create">
    <h1>Créer une commande fournisseur (Brouillon)</h1>

    <form method="POST" action="{{ route('purchase.orders.store') ?? '#store-order' }}">
        @csrf

        <div class="form-group">
            <label for="supplier_id">Fournisseur actif</label>
            <select id="supplier_id" name="supplier_id" required>
                <option value="">-- Sélectionner un fournisseur actif --</option>
                @foreach ( as )
                    @if (empty(['is_archived']))
                        <option value="{{ ['id'] }}">{{ ['name'] }}</option>
                    @endif
                @endforeach
            </select>
        </div>

        <div class="form-group">
            <label for="currency">Devise</label>
            <input id="currency" name="currency" type="text" maxlength="3" value="{{  ?? 'XAF' }}" required>
        </div>

        <fieldset>
            <legend>Ligne de commande (prix unitaire négocié conservé)</legend>
            <input type="hidden" name="lines[0][line_id]" value="line-1">

            <label for="product_id_0">Article</label>
            <select id="product_id_0" name="lines[0][product_id]" required>
                @foreach ( as )
                    <option value="{{ ['id'] }}">{{ ['sku'] }} — {{ ['label'] }}</option>
                @endforeach
            </select>

            <label for="ordered_quantity_0">Quantité commandée</label>
            <input id="ordered_quantity_0" name="lines[0][ordered_quantity]" type="text" value="1" required>

            <label for="negotiated_unit_price_0">Prix unitaire négocié</label>
            <input id="negotiated_unit_price_0" name="lines[0][negotiated_unit_price]" type="text" value="0.00" required>

            <label for="discount_amount_0">Remise ligne</label>
            <input id="discount_amount_0" name="lines[0][discount_amount]" type="text" value="0.00">

            <label for="tax_amount_0">Taxe ligne</label>
            <input id="tax_amount_0" name="lines[0][tax_amount]" type="text" value="0.00">
        </fieldset>

        <button type="submit" class="btn btn-primary">Enregistrer en brouillon</button>
    </form>
</section>