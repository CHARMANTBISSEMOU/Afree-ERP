(() => {
    const orderSubmit = document.querySelector('[data-purchase-submit]');
    const noArticles = document.querySelector('[data-purchase-no-articles]');
    const supplierSelect = document.getElementById('supplier_id');
    supplierSelect?.addEventListener('workflow:partner-created', () => {
        orderSubmit.dataset.hasSupplier = 'yes';
        orderSubmit.disabled = !noArticles.hidden;
        const message = document.querySelector('[data-purchase-no-supplier]');
        if (message) message.hidden = true;
    });

    const dialog = document.getElementById('purchase-new-article');
    if (!dialog || typeof dialog.showModal !== 'function') return;
    const form = dialog.querySelector('form');
    const unitSelect = form.elements.unit_id;
    const submit = form.querySelector('[type="submit"]');
    const cancel = dialog.querySelector('[data-purchase-cancel-article]');
    const error = dialog.querySelector('[data-purchase-article-error]');
    const unitNotice = dialog.querySelector('[data-purchase-unit-notice]');
    const orderNotice = document.querySelector('[data-purchase-article-notice]');
    let target;
    let unitsRequest;
    let saving = false;

    function showError(message = '') {
        error.textContent = message;
        error.hidden = message === '';
    }

    async function fetchUnits() {
        const options = [];
        const url = new URL(dialog.dataset.unitsUrl, window.location.origin);
        let page = 1;
        while (true) {
            url.searchParams.set('page', String(page));
            const response = await fetch(url, { headers: { Accept: 'application/json' } });
            if (!response.ok) throw new Error('Impossible de charger les unités du Catalogue.');
            const result = await response.json();
            if (!Array.isArray(result.data) || !Number.isInteger(result.last_page)) {
                throw new Error('La liste des unités n’a pas pu être lue.');
            }
            for (const unit of result.data) options.push({ id: unit.id, text: `${unit.code} · ${unit.name}` });
            if (page >= result.last_page) break;
            page++;
        }
        return options.sort((a, b) => a.text.localeCompare(b.text, 'fr'));
    }

    async function prepareUnits() {
        const request = unitsRequest ??= fetchUnits();
        try {
            const options = await request;
            if (request !== unitsRequest || !dialog.open) return;
            const selected = unitSelect.value;
            unitSelect.replaceChildren(new Option('Choisir une unité', ''));
            for (const unit of options) unitSelect.add(new Option(unit.text, unit.id, false, unit.id === selected));
            unitNotice.textContent = options.length === 0
                ? 'Aucune unité disponible. Ajoutez une unité dans les paramètres du Catalogue, puis rouvrez cette fenêtre.'
                : '';
            if (!options.length) unitsRequest = null;
            submit.disabled = options.length === 0;
        } catch {
            if (request !== unitsRequest) return;
            unitsRequest = null;
            if (!dialog.open) return;
            unitSelect.replaceChildren(new Option('Unités indisponibles', ''));
            unitNotice.textContent = 'Impossible de charger les unités. Fermez puis rouvrez cette fenêtre pour réessayer.';
            submit.disabled = true;
        }
    }

    for (const button of document.querySelectorAll('[data-purchase-create-article]')) {
        button.hidden = false;
    }
    document.querySelector('[data-purchase-order-lines]').addEventListener('click', (event) => {
        const button = event.target.closest('[data-purchase-create-article]');
        if (!button) return;
        target = document.getElementById(button.dataset.purchaseCreateArticle);
        if (!target) return;
        form.reset();
        submit.disabled = true;
        showError();
        dialog.showModal();
        prepareUnits();
    });

    dialog.querySelector('[data-purchase-refresh-units]')?.addEventListener('click', () => {
        if (saving) return;
        unitsRequest = null;
        prepareUnits();
    });
    cancel.addEventListener('click', () => dialog.close());
    dialog.addEventListener('cancel', (event) => {
        if (saving) event.preventDefault();
    });

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (saving || submit.disabled) return;
        saving = true;
        submit.disabled = true;
        cancel.disabled = true;
        showError();
        try {
            const response = await fetch(dialog.dataset.productsUrl, {
                method: 'POST',
                headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': form.elements._token.value },
                body: JSON.stringify({
                    name: form.elements.name.value.trim(),
                    sku: form.elements.sku.value.trim(),
                    unit_id: unitSelect.value,
                    type: 'stockable',
                }),
            });
            const result = await response.json().catch(() => ({}));
            if (response.status !== 201) {
                const details = result.errors && Object.values(result.errors).flat().join(' ');
                const message = response.status === 403
                    ? 'Votre compte ne peut pas créer un article dans Catalogue.'
                    : (response.status === 419
                        ? 'Votre session a expiré. Gardez cette commande ouverte pour ne pas perdre votre saisie.'
                        : details || 'L’article n’a pas pu être créé. Vérifiez la référence et l’unité.');
                showError(message);
                return;
            }
            if (!result.id || !result.sku || !result.name) {
                showError('Catalogue a répondu sans la fiche créée. Vérifiez la référence dans Catalogue avant de réessayer.');
                return;
            }

            const label = `${result.sku} — ${result.name}`;
            for (const select of document.querySelectorAll('[data-purchase-article]')) {
                if (!Array.from(select.options).some((option) => option.value === result.id)) {
                    select.add(new Option(label, result.id));
                }
            }
            target.value = result.id;
            orderNotice.textContent = `Article ${label} créé et ajouté à la ligne.`;
            document.querySelector('[data-purchase-no-articles]').hidden = true;
            orderSubmit.disabled = orderSubmit.dataset.hasSupplier !== 'yes';
            dialog.close();
            target.focus();
        } catch {
            showError('Impossible de joindre Catalogue. Avant de réessayer, vérifiez si la référence a déjà été enregistrée.');
        } finally {
            saving = false;
            submit.disabled = false;
            cancel.disabled = false;
        }
    });
})();
