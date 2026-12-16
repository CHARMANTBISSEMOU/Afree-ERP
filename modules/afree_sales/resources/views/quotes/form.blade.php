@extends('afree::layouts.app')
@section('content')
<div class="container py-4">
    <h1>{{ $quote ? 'Modifier le devis' : 'Nouveau devis' }}</h1>
    <a href="{{ route('sales.quotes.index') }}">Tous les devis</a>
    <form id="quote-customer-search-form" method="GET" class="border rounded-3 p-3 my-3 bg-light" aria-label="Rechercher un client">
        <label class="form-label" for="quote-client-search">Rechercher un client</label>
        <div class="d-flex flex-wrap gap-2">
            <input id="quote-client-search" name="client" value="{{ $termCustomer }}" class="form-control flex-grow-1" placeholder="Nom ou référence du client">
            <button type="submit" class="btn btn-outline-secondary">Rechercher</button>
        </div>
        <p id="quote-customer-status" class="form-text mb-0" role="status"></p>
    </form>
    @if($errors->any())
        <ul class="alert alert-danger" role="alert">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    @endif
    <form method="POST" action="{{ $quote ? route('sales.quotes.update', $quote->id) : route('sales.quotes.store') }}">
        @csrf
        @if($quote) @method('PATCH') @endif
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
            <label for="quote-client" class="form-label">Client</label>
            @if($canCreateCustomer)
            <a href="{{ route('partners.customers.create') }}" target="_blank" rel="noopener" id="quote-customer-new" class="btn btn-outline-primary btn-sm">Créer un client</a>
            @endif
        </div>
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
    @if($canCreateCustomer)
    <dialog id="quote-customer-dialog" class="border rounded-3 p-4" aria-labelledby="quote-customer-title" style="width:min(95vw,32rem)">
        <form id="quote-customer-create-form" action="{{ route('partners.customers.store') }}" method="post">
            @csrf
            <input type="hidden" name="is_customer" value="1">
            <h2 id="quote-customer-title" class="h4">Créer un client sans quitter le devis</h2>
            <p class="form-text">La fiche sera enregistrée dans Partenaires. Votre devis reste en cours de saisie.</p>
            <label class="form-label" for="quote-new-customer-kind">Type de client</label>
            <select class="form-select" id="quote-new-customer-kind" name="kind">
                <option value="company">Entreprise ou organisation</option><option value="individual">Particulier</option>
            </select>
            <label class="form-label mt-2" for="quote-new-customer-name">Nom</label>
            <input class="form-control" id="quote-new-customer-name" name="name" required maxlength="190" autofocus>
            <label class="form-label mt-2" for="quote-new-customer-tax">Identifiant fiscal (facultatif)</label>
            <input class="form-control" id="quote-new-customer-tax" name="tax_id" maxlength="50">
            <p class="mt-2 mb-0 text-danger" id="quote-customer-create-error" role="alert"></p>
            <div class="d-flex flex-wrap gap-2 mt-3">
                <button class="btn btn-primary" type="submit">Enregistrer et sélectionner</button>
                <button class="btn btn-outline-secondary" type="button" data-close-customer>Annuler</button>
            </div>
        </form>
    </dialog>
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

    const dialog = document.getElementById('quote-customer-dialog');
    if (dialog?.showModal) {
        const launcher = document.getElementById('quote-customer-new');
        const form = document.getElementById('quote-customer-create-form');
        const close = form.querySelector('[data-close-customer]');
        const save = form.querySelector('button[type="submit"]');
        const errors = document.getElementById('quote-customer-create-error');
        launcher.addEventListener('click', (event) => {
            if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            errors.textContent = '';
            dialog.showModal();
        });
        close.addEventListener('click', () => dialog.close());
        dialog.addEventListener('cancel', (event) => { if (save.disabled) event.preventDefault(); });
        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (save.disabled) return;
            save.disabled = close.disabled = true;
            errors.textContent = '';
            const formData = new FormData(form);
            try {
                const response = await fetch(form.action, {
                    method: 'POST', credentials: 'same-origin',
                    headers: { Accept: 'application/json' }, body: formData,
                });
                const result = await response.json().catch(() => ({}));
                if (!response.ok || !result.data?.id) {
                    const validation = Object.values(result.errors || {}).flat().join(' ');
                    throw new Error(validation || (response.status === 403
                        ? 'Vous n’avez pas le droit de créer un client.'
                        : 'Création impossible. Les informations de votre devis sont conservées.'));
                }
                customerSearch?.abort();
                const item = result.data;
                customerSelect.add(new Option(customerLabel(item), item.id, true, true));
                customerSelect.value = item.id;
                customerStatus.textContent = 'Client créé et sélectionné dans le devis.';
                form.reset();
                dialog.close();
                customerSelect.focus();
            } catch (error) {
                errors.textContent = error.message;
            } finally {
                save.disabled = close.disabled = false;
            }
        });
    }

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
