@extends('afree::layouts.app')
@section('content')
<div class="container py-4">
    <h1>{{ $quote ? 'Modifier le devis' : 'Nouveau devis' }}</h1>
    <a href="{{ route('sales.quotes.index') }}">Tous les devis</a>
    <form method="GET" class="border rounded-3 p-3 my-3 bg-light" aria-label="Rechercher un client">
        <label class="form-label" for="quote-client-search">Rechercher un client</label>
        <div class="d-flex flex-wrap gap-2">
            <input id="quote-client-search" name="client" value="{{ $termCustomer }}" class="form-control flex-grow-1" placeholder="Nom ou référence du client">
            <button type="submit" class="btn btn-outline-secondary">Rechercher</button>
        </div>
    </form>
    @if($errors->any())
        <ul class="alert alert-danger" role="alert">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    @endif
    <form method="POST" action="{{ $quote ? route('sales.quotes.update', $quote->id) : route('sales.quotes.store') }}">
        @csrf
        @if($quote) @method('PATCH') @endif
        <label for="quote-client" class="form-label">Client</label>
        <select required class="form-select" name="customer_id" id="quote-client">
            <option value="">Choisissez un client</option>
            @foreach($customers as $client)
                <option value="{{ $client->id }}" @selected($selected === $client->id)>{{ $client->name }} ({{ $client->reference }})</option>
            @endforeach
        </select>
        <label for="quote-validity" class="form-label mt-3">Valable jusqu’au</label>
        <input required name="valid_until" id="quote-validity" type="date" class="form-control" value="{{ old('valid_until', $quote?->valid_until ?? now()->addDays(30)->toDateString()) }}">
        <div class="mt-3 d-flex flex-wrap justify-content-between align-items-start gap-2">
            <div>
                <strong>Articles du devis</strong>
                <div class="form-text">Recherchez et sélectionnez un article actif du Catalogue. Prix et taxe seront calculés lors de l’enregistrement.</div>
            </div>
            @if($canCreateCatalogProduct)
                <a class="btn btn-outline-primary btn-sm" href="{{ route('catalog.products.create') }}" target="_blank" rel="noopener">Ajouter un article au Catalogue</a>
            @endif
        </div>
        @if($products->isEmpty())
            <div class="alert alert-warning mt-2" role="status">
                Aucun article actif n’est disponible. Ajoutez d’abord un produit ou un service au Catalogue.
                @if($canCreateCatalogProduct) <a href="{{ route('catalog.products.create') }}" target="_blank" rel="noopener">Créer un article</a>. @endif
            </div>
        @endif
        <div id="quote-lines" class="mt-2">
            @foreach($lines as $index => $line)
                @include('sales::quotes.line-fields', ['index' => $index, 'line' => $line])
            @endforeach
        </div>
        <template id="quote-line-template">
            @include('sales::quotes.line-fields', ['index' => 'NEW_LINE', 'line' => ['product_id'=>'', 'quantity'=>'1', 'discount_percent'=>'0']])
        </template>
        <button class="btn btn-outline-secondary" type="button" id="quote-add-line">Ajouter un article</button><br>
        <label for="quote-notes" class="form-label mt-3">Notes (facultatif)</label>
        <textarea id="quote-notes" name="notes" maxlength="2000" class="form-control">{{ old('notes', $quote?->notes) }}</textarea>
        <button class="btn btn-primary mt-3" type="submit">Enregistrer le brouillon</button>
    </form>
</div>
<script>
(() => {
    const body = document.getElementById('quote-lines');
    const template = document.getElementById('quote-line-template');
    const add = document.getElementById('quote-add-line');
    const searchUrl = @json(route('sales.quotes.products.search'));
    const typeLabels = { stockable: 'Produit stockable', consumable: 'Consommable', service: 'Service' };
    let next = body.children.length;
    const bindProductSearch = (row) => {
        const search = row.querySelector('[data-product-search]');
        const select = row.querySelector('[data-product-select]');
        const status = row.querySelector('[data-product-status]');
        let timer;
        let controller;
        search.addEventListener('input', () => {
            status.textContent = 'Recherche dans le Catalogue…';
            window.clearTimeout(timer);
            timer = window.setTimeout(async () => {
                controller?.abort();
                controller = new AbortController();
                const selectedId = select.value;
                const query = new URLSearchParams({ search: search.value.trim() });
                try {
                    const response = await fetch(`${searchUrl}?${query.toString()}`, {
                        headers: { Accept: 'application/json' },
                        credentials: 'same-origin',
                        signal: controller.signal,
                    });
                    if (!response.ok) throw new Error('Recherche indisponible.');
                    const { data } = await response.json();
                    const previous = [...select.options].find((option) => option.value === selectedId);
                    select.replaceChildren(new Option('Choisissez un article', ''));
                    if (previous && !data.some((product) => product.id === selectedId)) {
                        select.add(previous);
                    }
                    for (const product of data) {
                        const label = `${product.name} (${product.sku}) · ${typeLabels[product.type] || product.type}`;
                        select.add(new Option(label, product.id, false, product.id === selectedId));
                    }
                    if (data.length === 0 && !previous) {
                        select.add(new Option('Aucun article correspondant', '', true, true));
                    }
                    status.textContent = data.length === 0
                        ? 'Aucun article actif ne correspond à cette recherche.'
                        : `${data.length} article(s) disponible(s) dans le menu.`;
                    if (selectedId && [...select.options].some((option) => option.value === selectedId)) {
                        select.value = selectedId;
                    }
                } catch (error) {
                    if (error.name !== 'AbortError') {
                        status.textContent = 'La recherche a échoué. Les articles déjà chargés restent disponibles.';
                    }
                }
            }, 180);
        });
    };
    body.querySelectorAll('fieldset').forEach(bindProductSearch);
    add.addEventListener('click', () => {
        if (body.children.length >= 40) return;
        const row = template.content.cloneNode(true);
        for (const input of row.querySelectorAll('[name]')) input.name = input.name.replace('NEW_LINE', String(next));
        next++;
        body.append(row);
        bindProductSearch(body.lastElementChild);
        body.lastElementChild.querySelector('select').focus();
    });
    body.addEventListener('click', (event) => {
        const remove = event.target.closest('[data-remove-line]');
        if (remove && body.children.length > 1) remove.closest('fieldset').remove();
    });
})();
</script>
@endsection
