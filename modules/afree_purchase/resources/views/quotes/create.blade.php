@extends('afree::layouts.app')
@section('page_title', 'Créer une demande de prix · Afree-ERP')
@section('content')
<section class="container py-4">
    <nav aria-label="Achats"><a href="{{ route('purchase.quotes.index') }}">Demandes de prix</a></nav>
    <h1 class="my-4">Créer une demande de prix</h1>
    <p>Préparez la demande ici. Transmettez-la aux fournisseurs par votre canal habituel, puis consignez leurs réponses.</p>
    @if ($errors->any())
        <ul class="alert alert-danger">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    @endif
    <form method="get" class="d-flex flex-wrap align-items-end gap-2 mb-4">
        <label>Filtrer les fournisseurs <input class="form-control" name="supplier_search" value="{{ request('supplier_search') }}"></label>
        <label>Filtrer les articles <input class="form-control" name="product_search" value="{{ request('product_search') }}"></label>
        <button class="btn btn-outline-primary">Rechercher</button>
    </form>
    <form method="post" action="{{ route('purchase.quotes.store') }}" class="d-grid gap-3" id="purchase-quote-form">
        @csrf
        <label>Objet <input class="form-control" name="title" required maxlength="150" value="{{ old('title') }}"></label>
        <label>Devise <input class="form-control" name="currency" required maxlength="3" value="{{ old('currency', config('purchase.currency')) }}"></label>
        <label>Fournisseurs
            <select name="supplier_ids[]" class="form-select" multiple required size="6">
                @foreach ($suppliers as $supplier)
                    <option value="{{ $supplier->id }}" @selected(in_array($supplier->id, (array) old('supplier_ids', []), true))>{{ $supplier->name }}</option>
                @endforeach
            </select>
        </label>
        <fieldset>
            <legend>Articles et quantités</legend>
            <div data-quote-lines>
                @foreach (array_values((array) old('lines') ?: [[]]) as $index => $line)
                    <div class="d-flex flex-wrap align-items-end gap-2 mb-2" data-quote-line>
                        <label>Article <select class="form-select" name="lines[{{ $index }}][product_id]" data-field="product_id" required>
                            <option value="">Choisir un article</option>
                            @foreach ($products as $product)
                                <option value="{{ $product->id }}" @selected(($line['product_id'] ?? null) === $product->id)>{{ $product->sku }} · {{ $product->name }}</option>
                            @endforeach
                        </select></label>
                        <label>Quantité <input class="form-control" name="lines[{{ $index }}][quantity]" data-field="quantity" inputmode="decimal" required value="{{ $line['quantity'] ?? '' }}"></label>
                        <button class="btn btn-outline-secondary" type="button" data-remove-line>Retirer</button>
                    </div>
                @endforeach
            </div>
            <button class="btn btn-outline-primary" type="button" data-add-line>Ajouter une ligne</button>
        </fieldset>
        <div><button class="btn btn-primary">Enregistrer la demande</button></div>
    </form>
</section>
<script>
    (() => {
        const form = document.getElementById('purchase-quote-form');
        const lines = form.querySelector('[data-quote-lines]');
        const add = form.querySelector('[data-add-line]');
        const template = lines.firstElementChild.cloneNode(true);
        template.querySelectorAll('[data-field]').forEach(field => field.value = '');

        function renumber() {
            const rows = [...lines.children];
            rows.forEach((row, index) => {
                row.querySelectorAll('[data-field]').forEach(field => {
                    field.name = 'lines[' + index + '][' + field.dataset.field + ']';
                });
                row.querySelector('[data-remove-line]').disabled = rows.length === 1;
            });
            add.disabled = rows.length >= 30;
        }

        add.addEventListener('click', () => {
            lines.append(template.cloneNode(true));
            renumber();
            lines.lastElementChild.querySelector('select').focus();
        });
        lines.addEventListener('click', event => {
            const remove = event.target.closest('[data-remove-line]');
            if (remove && lines.children.length > 1) {
                remove.closest('[data-quote-line]').remove();
                renumber();
                add.focus();
            }
        });
        renumber();
    })();
</script>
@endsection
