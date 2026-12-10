(() => {
    const form = document.querySelector('#extension-install');
    if (!form || !window.fetch || !window.ReadableStream || !window.TextDecoder) return;
    const view = document.querySelector('#installation-progress');
    const message = document.querySelector('#installation-message');
    const open = document.querySelector('#installation-open');
    const close = document.querySelector('#installation-close');
    const button = form.querySelector('button[type=submit]');
    const steps = [...view.querySelectorAll('[data-step]')];
    const labels = {
        checking: 'Vérification des prérequis…',
        downloading: 'Récupération du paquet depuis le catalogue…',
        installing: 'Installation et activation…',
    };
    let busy = false;
    const paint = (stage) => {
        const index = steps.findIndex((step) => step.dataset.step === stage);
        steps.forEach((step, i) => {
            step.toggleAttribute('aria-current', i === index);
            if (i === index) step.setAttribute('aria-current', 'step');
            step.dataset.done = String(stage === 'ready' || (index >= 0 && i < index));
        });
        view.dataset.state = stage;
    };
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (busy) return;
        busy = true;
        button.disabled = true;
        open.hidden = true;
        close.hidden = true;
        view.hidden = false;
        message.textContent = 'Connexion au socle…';
        paint('waiting');
        let successful = false;
        const abort = new AbortController();
        const deadline = setTimeout(() => abort.abort(), 45000);
        try {
            const response = await fetch(form.action, {
                method: 'POST', body: new FormData(form), credentials: 'same-origin',
                headers: {Accept: 'application/x-ndjson'}, signal: abort.signal,
            });
            if (!response.ok || !response.body || !response.headers.get('content-type')?.includes('application/x-ndjson')) {
                throw new Error('Le socle ne répond pas à cette demande. Actualisez la page et réessayez.');
            }
            const reader = response.body.getReader();
            const decoder = new TextDecoder();
            let buffer = '';
            function consume(line) {
                if (!line.trim()) return;
                const data = JSON.parse(line);
                if (Object.hasOwn(labels, data.stage)) {
                    paint(data.stage);
                    message.textContent = typeof data.message === 'string' ? data.message : labels[data.stage];
                } else if (data.stage === 'ready') {
                    const target = new URL(data.url,location.href);
                    if (target.origin !== location.origin || !target.pathname.startsWith('/espace/')) throw new Error('Adresse de l’extension invalide.');
                    paint('ready');
                    message.textContent = 'Extension prête. Elle est maintenant disponible dans votre espace.';
                    open.href = target.href;
                    open.hidden = false;
                    close.hidden = false;
                    successful = true;
                } else if (data.stage === 'error') {
                    throw new Error(data.message || 'Installation interrompue.');
                }
            }
            for (;;) {
                const {value, done} = await reader.read();
                buffer += decoder.decode(value,{stream:!done});
                let end;
                while ((end = buffer.indexOf('\n')) >= 0) {
                    consume(buffer.slice(0,end));
                    buffer = buffer.slice(end+1);
                }
                if (done) break;
            }
            consume(buffer);
            if (!successful) throw new Error('Le résultat n’a pas été confirmé. Actualisez avant de réessayer.');
        } catch (error) {
            view.dataset.state = 'error';
            message.textContent = error.name === 'AbortError'
                ? 'Le délai est dépassé. Actualisez pour vérifier si l’installation s’est terminée.'
                : error.message || 'Connexion interrompue. Réessayez.';
        } finally {
            clearTimeout(deadline);
            busy = false;
            button.disabled = successful;
            if (successful) button.textContent = 'Installée';
        }
    });
})();
