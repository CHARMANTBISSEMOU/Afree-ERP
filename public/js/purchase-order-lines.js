(() => {
    const form = document.querySelector('[data-purchase-order-form]');
    if (!form) return;

    const list = form.querySelector('[data-purchase-order-lines]');
    const template = form.querySelector('[data-purchase-line-template]');
    const add = form.querySelector('[data-purchase-add-line]');
    const status = form.querySelector('[data-purchase-line-status]');
    const maxLines = 50;
    let nextIndex = list.children.length;

    const update = () => {
        [...list.children].forEach((line, index) => {
            line.querySelector('[data-purchase-line-number]').textContent = `Produit ${index + 1}`;
            const remove = line.querySelector('[data-purchase-remove-line]');
            if (remove) {
                remove.hidden = false;
                remove.setAttribute('aria-label', `Retirer le produit ${index + 1}`);
            }
        });
        add.disabled = list.children.length >= maxLines;
    };

    add.addEventListener('click', () => {
        if (list.children.length >= maxLines) return;
        const clone = template.content.cloneNode(true);
        for (const node of clone.querySelectorAll('[name], [id], [for], [data-purchase-create-article]')) {
            for (const attr of ['name', 'id', 'for', 'data-purchase-create-article']) {
                const value = node.getAttribute(attr);
                if (value) node.setAttribute(attr, value.replace('__row__', String(nextIndex)));
            }
        }
        nextIndex++;
        const select = clone.querySelector('[data-purchase-article]');
        select.replaceChildren();
        for (const option of list.querySelector('[data-purchase-article]').options) {
            select.add(new Option(option.text, option.value));
        }
        select.value = '';
        const create = clone.querySelector('[data-purchase-create-article]');
        if (create && typeof document.getElementById('purchase-new-article')?.showModal === 'function') create.hidden = false;
        list.append(clone);
        update();
        select.focus();
        status.textContent = add.disabled ? 'La commande contient 50 lignes, le maximum du formulaire.' : `Produit ${list.children.length} ajouté.`;
    });

    list.addEventListener('click', (event) => {
        const remove = event.target.closest('[data-purchase-remove-line]');
        if (!remove) return;
        remove.closest('[data-purchase-line]').remove();
        update();
        status.textContent = 'Ligne retirée.';
        add.focus();
    });

    add.hidden = false;
    update();
})();
