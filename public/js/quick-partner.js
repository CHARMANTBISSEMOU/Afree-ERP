(() => {
    document.querySelectorAll('[data-quick-partner]').forEach((dialog) => {
        if (typeof dialog.showModal !== 'function') return;
        const select = document.getElementById(dialog.dataset.select);
        const launcher = document.getElementById(dialog.dataset.launcher);
        const feedback = document.getElementById(dialog.dataset.status);
        const form = dialog.querySelector('form');
        const close = form.querySelector('[data-partner-close]');
        const save = form.querySelector('button[type="submit"]');
        const error = form.querySelector('[data-partner-error]');
        launcher.addEventListener('click', (event) => {
            if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            error.textContent = '';
            dialog.showModal();
        });
        close.addEventListener('click', () => dialog.close());
        dialog.addEventListener('cancel', (event) => { if (save.disabled) event.preventDefault(); });
        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (save.disabled) return;
            save.disabled = close.disabled = true;
            error.textContent = '';
            try {
                const response = await fetch(form.action, {
                    method: 'POST', credentials: 'same-origin',
                    headers: { Accept: 'application/json' }, body: new FormData(form),
                });
                const result = await response.json().catch(() => ({}));
                if (!response.ok || !result.data?.id) {
                    error.textContent = Object.values(result.errors || {}).flat().join(' ') || ({
                        403: 'Vous n’avez pas le droit de créer cette fiche.',
                        419: 'Votre session a expiré. Gardez cette page ouverte pour conserver la saisie.',
                    }[response.status] || 'Création impossible. La saisie en cours est conservée.');
                    return;
                }
                const item = result.data;
                if (![...select.options].some((option) => option.value === item.id)) {
                    select.add(new Option(`${item.name} (${item.reference})`, item.id));
                }
                select.value = item.id;
                select.dispatchEvent(new CustomEvent('workflow:partner-created'));
                feedback.textContent = dialog.dataset.success;
                form.reset();
                dialog.close();
                select.focus();
            } catch {
                error.textContent = 'Connexion interrompue. Vérifiez dans Partenaires si la fiche a été créée avant de réessayer.';
            } finally {
                save.disabled = close.disabled = false;
            }
        });
    });
})();
