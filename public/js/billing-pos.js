(() => {
    'use strict';
    const form = document.querySelector('[data-pos-form]');
    if (!form) return;
    const get = key => form.querySelector(`[data-pos-${key}]`);
    const catalog = get('products');
    const group = get('categories');
    const input = get('search');
    const list = get('cart');
    const buy = get('submit');
    const precision = Number(form.dataset.posPrecision);
    const decimals = 10n ** BigInt(precision);
    const cartMax = Number(form.dataset.posMax);
    const cur = form.dataset.posCurrency;
    const currencyLabel = cur === 'XAF' || cur === 'XOF' ? 'FCFA' : cur;
    const number = new Intl.NumberFormat('fr-FR');
    const intMax = 9223372036854775807n;
    const maxQuantity = 1000000n * 1000n;
    const lines = new Map();

    let category = '';
    let page = 1;
    let searchTimer;
    let fetching;
    let entryCounter = 0;

    const unitValue = (value, scale) => {
        const normalized = String(value ?? '').trim().replace(',', '.');
        if (!/^\d{1,12}(?:\.\d{1,4})?$/.test(normalized)) return null;
        const [major, minor = ''] = normalized.split('.');
        if (minor.slice(scale).replace(/0/g, '') !== '') return null;
        return BigInt(major) * (10n ** BigInt(scale)) + BigInt(minor.slice(0, scale).padEnd(scale, '0') || '0');
    };
    const format = value => {
        const major = number.format(value / decimals);
        const minor = precision ? ',' + String(value % decimals).padStart(precision, '0') : '';
        return major + minor + ' ' + currencyLabel;
    };
    const say = message => { get('cart-status').textContent = message; };
    const rounding = (numerator, divisor) => (numerator + divisor / 2n) / divisor;
    const validProduct = product => product
        && typeof product.id === 'string' && /^[a-f0-9-]{36}$/i.test(product.id)
        && typeof product.name === 'string' && product.name !== ''
        && product.currency === cur && unitValue(product.unit_price, precision) !== null
        && unitValue(product.tax_rate, 3) !== null && unitValue(product.tax_rate, 3) <= 100000n;

    function updateTotals() {
        let net = 0n;
        let tax = 0n;
        let invalid = false;
        for (const line of lines.values()) {
            const qty = unitValue(line.quantity.value, 3);
            const good = qty !== null && qty > 0n && qty <= maxQuantity;
            line.quantity.setAttribute('aria-invalid', String(!good));
            line.quantity.setCustomValidity(good ? '' : 'Saisissez une quantité positive, avec trois décimales maximum.');
            line.minus.disabled = good && qty <= 1000n;
            line.plus.disabled = good && qty > maxQuantity - 1000n;
            if (!good) {
                line.total.textContent = '—';
                invalid = true;
                continue;
            }
            const amount = rounding(line.price * qty, 1000n);
            const duty = rounding(amount * line.rate, 100000n);
            net += amount;
            tax += duty;
            line.total.textContent = format(amount + duty);
        }
        const tooLarge = net + tax > intMax;
        get('net').textContent = invalid ? '—' : format(net);
        get('tax').textContent = invalid ? '—' : format(tax);
        get('total').textContent = invalid || tooLarge ? '—' : format(net + tax);
        get('count').textContent = lines.size + (lines.size === 1 ? ' article' : ' articles');
        get('empty').hidden = lines.size > 0;
        buy.disabled = !lines.size || invalid || tooLarge;
        if (tooLarge) say('Le total dépasse le montant maximal autorisé.');
    }

    function el(tag, text, className) {
        const node = document.createElement(tag);
        if (text !== undefined) node.textContent = text;
        if (className) node.className = className;
        return node;
    }
    function button(name, label, className = 'secondary') {
        const b = el('button', name, className);
        b.type = 'button';
        if (label) b.setAttribute('aria-label', label);
        return b;
    }
    function qText(q) {
        const fraction = String(q % 1000n).padStart(3, '0').replace(/0+$/, '');
        return String(q / 1000n) + (fraction ? ',' + fraction : '');
    }
    function hidden(name, value) {
        const field = el('input');
        field.type = 'hidden';
        field.name = name;
        field.value = String(value);
        return field;
    }

    function addProduct(product, initial = '1', announce = true) {
        if (!validProduct(product)) {
            if (announce) say('Le prix de ce produit est indisponible dans la devise de la facture.');
            return false;
        }
        if (lines.has(product.id)) {
            const current = lines.get(product.id);
            const qty = unitValue(current.quantity.value, 3);
            if (qty === null || qty < 1n || qty > maxQuantity - 1000n) {
                say('Vérifiez la quantité de ' + product.name + ' avant de l’ajouter de nouveau.');
                return false;
            }
            current.quantity.value = qText(qty + 1000n);
            updateTotals();
            if (announce) say('Quantité augmentée pour ' + product.name + '.');
            return true;
        }
        if (lines.size >= cartMax) {
            say('Le panier contient déjà ' + cartMax + ' articles différents.');
            return false;
        }

        const index = entryCounter++;
        const fields = `lines[${index}]`;
        const price = unitValue(product.unit_price, precision);
        const rate = unitValue(product.tax_rate, 3);
        const row = el('li');
        const title = el('div', undefined, 'pos-cart-line-head');
        const name = el('strong', product.name);
        const remove = button('Retirer', 'Retirer ' + product.name + ' du panier', 'pos-remove');
        title.append(name, remove);
        const unit = el('small', 'Prix unitaire HT : ' + format(price));
        const foot = el('div', undefined, 'pos-cart-line-foot');
        const controls = el('div', undefined, 'pos-quantity-controls');
        const minus = button('−', 'Diminuer la quantité de ' + product.name);
        const plus = button('+', 'Augmenter la quantité de ' + product.name);
        const quantity = el('input');
        quantity.type = 'text';
        quantity.name = fields + '[quantity]';
        quantity.inputMode = 'decimal';
        quantity.maxLength = 11;
        quantity.value = String(initial).replace('.', ',');
        quantity.setAttribute('aria-label', 'Quantité de ' + product.name);
        controls.append(minus, quantity, plus);
        const total = el('strong');
        total.setAttribute('aria-label', 'Total TTC de ' + product.name);
        foot.append(controls, total);
        row.append(title, unit, foot,
            hidden(fields + '[catalog_id]', product.id),
            hidden(fields + '[seen_unit_price]', product.unit_price),
            hidden(fields + '[seen_tax_rate]', product.tax_rate));
        lines.set(product.id, { row, price, rate, quantity, minus, plus, total });
        list.append(row);

        const change = delta => {
            const qty = unitValue(quantity.value, 3);
            const next = (qty !== null && qty > 0n ? qty : 0n) + delta;
            if (next > 0n && next <= maxQuantity) quantity.value = qText(next);
            updateTotals();
        };
        minus.addEventListener('click', () => change(-1000n));
        plus.addEventListener('click', () => change(1000n));
        quantity.addEventListener('input', () => { say(''); updateTotals(); });
        quantity.addEventListener('keydown', event => {
            if (event.key === 'Enter' && !event.isComposing) { event.preventDefault(); updateTotals(); }
        });
        remove.addEventListener('click', () => {
            const neighboring = row.nextElementSibling ?? row.previousElementSibling;
            lines.delete(product.id);
            row.remove();
            updateTotals();
            (neighboring?.querySelector('.pos-remove') ?? input).focus({ preventScroll: true });
            say(product.name + ' retiré du panier.');
        });

        updateTotals();
        if (announce) say(product.name + ' ajouté au panier.');
        return true;
    }

    function renderCategories(categories) {
        const selected = group.contains(document.activeElement);
        group.replaceChildren();
        const all = [{ id: '', name: 'Tous les produits' }, ...categories];
        if (!all.some(entry => entry.id === 'uncategorized')) all.push({ id: 'uncategorized', name: 'Sans catégorie' });
        for (const filter of all) {
            const b = button(filter.name, filter.name);
            b.setAttribute('aria-pressed', String(filter.id === category));
            b.addEventListener('click', () => {
                category = filter.id;
                page = 1;
                renderCategories(categories);
                load();
            });
            group.append(b);
            if (selected && filter.id === category) b.focus({ preventScroll: true });
        }
    }

    async function load() {
        fetching?.abort();
        const request = new AbortController();
        fetching = request;
        const url = new URL(form.dataset.posGridUrl, location.href);
        const focusWasPager = [get('prev'), get('next')].includes(document.activeElement);
        if (category) url.searchParams.set('category', category);
        if (input.value.trim()) url.searchParams.set('search', input.value.trim());
        url.searchParams.set('page', String(page));
        get('products-status').textContent = 'Chargement du catalogue…';
        catalog.setAttribute('aria-busy', 'true');
        try {
            const res = await fetch(url, { headers: { Accept: 'application/json' }, signal: request.signal, credentials: 'same-origin' });
            const json = await res.json();
            if (!res.ok || !Array.isArray(json.data) || !Array.isArray(json.categories)) throw new Error();
            if (request.signal.aborted) return;
            renderCategories(json.categories);
            catalog.replaceChildren();
            for (const product of json.data) {
                const item = el('li');
                const label = button('', 'Ajouter ' + product.name, 'pos-product');
                label.append(el('strong', product.name), el('small', product.sku ?? ''));
                if (validProduct(product)) {
                    const value = unitValue(product.unit_price, precision);
                    label.append(el('span', format(value) + ' HT', 'pos-product-price'));
                    label.addEventListener('click', () => addProduct(product));
                } else {
                    label.append(el('span', 'Tarif indisponible', 'pos-product-price'));
                    label.disabled = true;
                }
                item.append(label);
                catalog.append(item);
            }
            get('products-status').textContent = json.data.length ? '' : 'Aucun produit ne correspond à cette sélection.';
            get('prev').hidden = page <= 1;
            get('next').hidden = !json.meta?.has_more;
            if (focusWasPager) (catalog.querySelector('button:not(:disabled)') ?? input).focus({ preventScroll: true });
        } catch (error) {
            if (request.signal.aborted) return;
            catalog.replaceChildren();
            get('prev').hidden = true;
            get('next').hidden = true;
            get('products-status').textContent = 'Impossible de charger les produits. Vérifiez la connexion et réessayez.';
            const retry = button('Réessayer');
            retry.addEventListener('click', load);
            get('products-status').append(' ', retry);
        } finally {
            if (!request.signal.aborted) catalog.setAttribute('aria-busy', 'false');
        }
    }

    input.addEventListener('input', () => {
        clearTimeout(searchTimer);
        page = 1;
        searchTimer = setTimeout(load, 220);
    });
    input.addEventListener('keydown', event => {
        if (event.key === 'Enter' && !event.isComposing) {
            event.preventDefault();
            clearTimeout(searchTimer);
            page = 1;
            load();
        }
    });
    get('prev').addEventListener('click', () => { if (page > 1) { page--; load(); } });
    get('next').addEventListener('click', () => { page++; load(); });
    document.addEventListener('afree:invoice-catalog-product', event => {
        if (addProduct(event.detail)) event.preventDefault();
    });
    form.addEventListener('submit', event => {
        updateTotals();
        if (buy.disabled) event.preventDefault();
        else buy.disabled = true;
    });
    window.addEventListener('pageshow', () => updateTotals());

    try {
        const restored = JSON.parse(get('previous').textContent);
        if (Array.isArray(restored)) restored.forEach(line => addProduct(line.product, line.quantity, false));
    } catch { say('Impossible de restaurer le panier. Sélectionnez de nouveau les produits.'); }
    updateTotals();
    load();
})();
