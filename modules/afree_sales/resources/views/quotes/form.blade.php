@extends('afree::layouts.app')
@section('page_title', $quote ? 'Modifier le devis · Afree-ERP' : 'Nouveau devis · Afree-ERP')
@push('afree_head')
<link rel="stylesheet" href="{{ asset('css/afree-sales-quotes.css') }}?v=1">
@endpush
@section('content')
<div class="sales-quote-page">
    <a class="quote-back" href="{{ route('sales.quotes.index') }}">Tous les devis</a>
    <header class="quote-header">
        <h1>{{ $quote ? 'Modifier le devis' : 'Nouveau devis' }}</h1>
        <p>Choisissez le client, puis ajoutez les articles et leurs prix.</p>
    </header>
    <form id="quote-customer-search-form" method="GET" class="quote-card" aria-label="Rechercher un client">
        <label class="form-label" for="quote-client-search">Rechercher un client</label>
        <div class="quote-search-actions">
            <input id="quote-client-search" name="client" value="{{ $termCustomer }}" class="form-control flex-grow-1" placeholder="Nom ou référence du client">
            <button type="submit" class="btn secondary">Rechercher</button>
        </div>
        <p id="quote-customer-status" class="quote-hint" role="status"></p>
    </form>
    @if($errors->any())
        <ul class="alert alert-danger" role="alert">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    @endif
    <form method="POST" action="{{ $quote ? route('sales.quotes.update', $quote->id) : route('sales.quotes.store') }}">
        @csrf
        @if($quote) @method('PATCH') @endif
        <section class="quote-card" aria-labelledby="quote-customer-title">
            <div class="quote-card-head">
                <h2 id="quote-customer-title">Client et validité</h2>
                @if($canCreateCustomer)
                    <a href="{{ route('partners.customers.create') }}" target="_blank" rel="noopener" id="quote-customer-new" class="btn secondary">Créer un client</a>
                @endif
            </div>
            <div class="quote-form-grid">
                <div>
                    <label for="quote-client">Client</label>
                    <select required name="customer_id" id="quote-client">
                        <option value="">Choisissez un client</option>
                        @foreach($customers as $client)
                            <option value="{{ $client->id }}" @selected($selected === $client->id)>{{ $client->name }} ({{ $client->reference }})</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="quote-validity">Valable jusqu’au</label>
                    <input required name="valid_until" id="quote-validity" type="date" value="{{ old('valid_until', $quote?->valid_until ?? now()->addDays(30)->toDateString()) }}">
                </div>
            </div>
        </section>
        <section class="quote-card" aria-labelledby="quote-articles-title">
            <div class="quote-card-head">
                <div>
                    <h2 id="quote-articles-title">Articles du devis</h2>
                    <p class="quote-hint" id="quote-price-hint">Saisissez un prix propre au devis ou laissez le champ vide pour appliquer le tarif du catalogue. En modification, effacez le prix enregistré pour reprendre le tarif du catalogue. La taxe reste celle de l’article.</p>
                </div>
                @if($canCreateCatalogProduct)
                    <a class="btn secondary" href="{{ route('catalog.products.create') }}" target="_blank" rel="noopener">Ajouter un article au Catalogue</a>
                @endif
            </div>
            @if($products->isEmpty())
                <div class="alert alert-warning" role="status">
                    Aucun article actif n’est disponible. Ajoutez d’abord un produit ou un service au Catalogue.
                    @if($canCreateCatalogProduct) <a href="{{ route('catalog.products.create') }}" target="_blank" rel="noopener">Créer un article</a>. @endif
                </div>
            @endif
            <div id="quote-lines">
                @foreach($lines as $index => $line)
                    @include('sales::quotes.line-fields', ['index' => $index, 'line' => $line])
                @endforeach
            </div>
            <template id="quote-line-template">
                @include('sales::quotes.line-fields', ['index' => 'NEW_LINE', 'line' => ['product_id'=>'', 'quantity'=>'1', 'discount_percent'=>'0']])
            </template>
            <div class="quote-actions">
                <button class="secondary" type="button" id="quote-add-line">Ajouter un article</button>
            </div>
            <p id="quote-line-status" class="quote-hint" role="status"></p>
        </section>
        <section class="quote-card">
            <label for="quote-notes">Notes (facultatif)</label>
            <textarea id="quote-notes" name="notes" maxlength="2000">{{ old('notes', $quote?->notes) }}</textarea>
        </section>
        <div class="quote-actions quote-submit">
            <button type="submit">Enregistrer le brouillon</button>
            <a class="btn secondary" href="{{ $quote ? route('sales.quotes.show', $quote->id) : route('sales.quotes.index') }}">Annuler</a>
        </div>
    </form>
    @if($canCreateCustomer)
    @include('afree::workflows.quick-partner', [
        'dialogId' => 'quote-customer-dialog', 'selectId' => 'quote-client', 'launcherId' => 'quote-customer-new',
        'storeUrl' => route('partners.customers.store'), 'roleField' => 'is_customer',
        'title' => 'Créer un client sans quitter le devis', 'statusId' => 'quote-customer-status',
        'success' => 'Client créé et sélectionné dans le devis.',
    ])
    @endif
</div>
<script>
(() => {
    const body = document.getElementById('quote-lines');
    const template = document.getElementById('quote-line-template');
    const add = document.getElementById('quote-add-line');
    const customerSelect = document.getElementById('quote-client');
    const customerSearchForm = document.getElementById('quote-customer-search-form');
    const customerStatus = document.getElementById('quote-customer-status');
    const customerSearchUrl = @json(route('sales.quotes.customers.search'));
    let customerSearch;
    const customerLabel = (item) => `${item.name} (${item.reference})`;
    customerSearchForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        customerSearch?.abort();
        const pending = customerSearch = new AbortController();
        const query = new URLSearchParams({ search: document.getElementById('quote-client-search').value.trim() });
        customerStatus.textContent = 'Recherche des clients…';
        try {
            const response = await fetch(`${customerSearchUrl}?${query}`, {
                headers: { Accept: 'application/json' }, credentials: 'same-origin', signal: pending.signal,
            });
            if (!response.ok) throw new Error();
            const { data } = await response.json();
            if (pending.signal.aborted) return;
            const previous = customerSelect.selectedOptions[0];
            customerSelect.replaceChildren(new Option('Choisissez un client', ''));
            if (previous?.value && !data.some((item) => item.id === previous.value)) customerSelect.add(previous);
            for (const item of data) customerSelect.add(new Option(customerLabel(item), item.id));
            customerSelect.value = previous?.value ?? '';
            customerStatus.textContent = data.length ? `${data.length} client(s) trouvé(s).` : 'Aucun client actif ne correspond.';
        } catch (error) {
            if (error.name !== 'AbortError') customerStatus.textContent = 'Recherche impossible. Votre devis reste inchangé.';
        }
    });

    customerSelect.addEventListener('workflow:partner-created', () => customerSearch?.abort());

    const searchUrl = @json(route('sales.quotes.products.search'));
    const typeLabels = { stockable: 'Produit stockable', consumable: 'Consommable', service: 'Service' };
    const announce = document.getElementById('quote-line-status');
    let next = body.children.length;
    const refreshRows = () => {
        const rows = [...body.children];
        rows.forEach((row, index) => {
            row.querySelector('[data-line-position]').textContent = String(index + 1);
            const remove = row.querySelector('[data-remove-line]');
            remove.hidden = rows.length === 1;
            remove.setAttribute('aria-label', `Retirer l’article ${index + 1}`);
        });
        add.disabled = rows.length >= 40;
    };
    const bindProductSearch = (row) => {
        const search = row.querySelector('[data-product-search]');
        const select = row.querySelector('[data-product-select]');
        const status = row.querySelector('[data-product-status]');
        const price = row.querySelector('[data-unit-price]');
        let pricedProduct = select.value;
        select.addEventListener('change', () => {
            // Never silently carry the previous article’s saved amount to a different article.
            if (pricedProduct && pricedProduct !== select.value) price.value = '';
            pricedProduct = select.value;
        });
        let timer;
        let controller;
        search.addEventListener('input', () => {
            controller?.abort();
            status.textContent = 'Recherche dans le Catalogue…';
            window.clearTimeout(timer);
            timer = window.setTimeout(async () => {
                controller?.abort();
                const pending = controller = new AbortController();
                const query = new URLSearchParams({ search: search.value.trim() });
                try {
                    const response = await fetch(`${searchUrl}?${query.toString()}`, {
                        headers: { Accept: 'application/json' },
                        credentials: 'same-origin',
                        signal: pending.signal,
                    });
                    if (!response.ok) throw new Error('Recherche indisponible.');
                    const { data } = await response.json();
                    if (pending.signal.aborted) return;
                    const selectedId = select.value;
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
    refreshRows();
    add.addEventListener('click', () => {
        if (body.children.length >= 40) return;
        const row = template.content.cloneNode(true);
        for (const input of row.querySelectorAll('[name]')) input.name = input.name.replace('NEW_LINE', String(next));
        next++;
        body.append(row);
        bindProductSearch(body.lastElementChild);
        refreshRows();
        announce.textContent = 'Article ajouté.';
        body.lastElementChild.querySelector('select').focus();
    });
    body.addEventListener('click', (event) => {
        const remove = event.target.closest('[data-remove-line]');
        if (remove && body.children.length > 1) {
            const row = remove.closest('fieldset');
            (row.nextElementSibling ?? row.previousElementSibling).querySelector('select').focus();
            row.remove();
            refreshRows();
            announce.textContent = 'Article retiré.';
        }
    });
})();
</script>
@endsection
