<button type="button" class="secondary" data-catalog-scan="{{ $target }}">Scanner</button>
@once
<dialog id="catalog-scanner" class="catalog-dialog" aria-labelledby="catalog-scanner-title">
<h2 id="catalog-scanner-title">Scanner un code-barres</h2>
<p class="catalog-help">Avec un lecteur USB, placez le curseur dans le champ puis scannez. Vous pouvez aussi saisir le code au clavier.</p>
<p data-scan-status role="status"></p>
<video playsinline muted hidden></video>
<div class="catalog-actions">
<button type="button" data-scan-camera>Utiliser la caméra</button>
<button type="button" class="secondary" data-scan-manual>Saisir ou utiliser un lecteur</button>
<button type="button" class="secondary" data-scan-close>Fermer</button>
</div>
</dialog>
<script>
(() => {
    const dialog = document.getElementById('catalog-scanner');
    const video = dialog.querySelector('video');
    const status = dialog.querySelector('[data-scan-status]');
    const camera = dialog.querySelector('[data-scan-camera]');
    let input, stream, timer, attempt = 0;
    function stop() {
        attempt++;
        clearTimeout(timer);
        stream?.getTracks().forEach(track => track.stop());
        stream = null;
        video.srcObject = null;
        video.hidden = true;
        camera.disabled = false;
    }
    dialog.addEventListener('close', () => { stop(); input?.focus(); });
    dialog.querySelector('[data-scan-manual]').addEventListener('click', () => dialog.close());
    dialog.querySelector('[data-scan-close]').addEventListener('click', () => dialog.close());
    // Un lecteur USB peut ajouter Entrée au code : ne jamais enregistrer la fiche avec cette touche.
    document.addEventListener('keydown', event => {
        if (event.key === 'Enter' && event.target?.id === 'catalog-create-barcode') event.preventDefault();
    });
    document.addEventListener('click', event => {
        const trigger = event.target.closest('[data-catalog-scan]');
        if (!trigger) return;
        input = document.getElementById(trigger.dataset.catalogScan);
        status.textContent = '';
        dialog.showModal();
    });
    camera.addEventListener('click', async () => {
        if (!navigator.mediaDevices?.getUserMedia || !('BarcodeDetector' in window)) {
            status.textContent = 'La lecture par caméra est indisponible dans ce navigateur. Utilisez le champ de saisie ou un lecteur USB.';
            return;
        }
        camera.disabled = true;
        const current = ++attempt;
        status.textContent = 'Autorisez la caméra, puis placez le code dans le cadre.';
        try {
            const detector = new BarcodeDetector();
            const media = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' } }, audio: false });
            if (current !== attempt || !dialog.open) {
                media.getTracks().forEach(track => track.stop());
                return;
            }
            stream = media;
            video.srcObject = media;
            video.hidden = false;
            await video.play();
            const read = async () => {
                if (current !== attempt) return;
                try {
                    const [code] = await detector.detect(video);
                    if (current !== attempt) return;
                    if (code?.rawValue) {
                        if (code.rawValue.length > 80) {
                            stop();
                            status.textContent = 'Ce code dépasse 80 caractères. Vérifiez le code ou saisissez-le.';
                            return;
                        }
                        input.value = code.rawValue;
                        input.dispatchEvent(new Event('input', { bubbles:true }));
                        const search = input.form;
                        const exact = search?.querySelector('[data-catalog-exact-barcode]');
                        if (exact) {
                            exact.value = code.rawValue;
                            exact.disabled = false;
                        }
                        stop();
                        dialog.close();
                        if (exact) search.requestSubmit();
                        return;
                    }
                    timer = setTimeout(read, 150);
                } catch {
                    if (current !== attempt) return;
                    stop();
                    status.textContent = 'La caméra ne peut pas lire ce code. Utilisez la saisie ou un lecteur USB.';
                }
            };
            read();
        } catch {
            if (current !== attempt) return;
            stop();
            status.textContent = 'La caméra est inaccessible. Utilisez la saisie ou un lecteur USB.';
        }
    });
})();
</script>
@endonce
