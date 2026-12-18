(() => {
    'use strict';
    const scan = document.querySelector('[data-invoice-scan]');
    if (!scan) return;

    const start = scan.querySelector('[data-invoice-scan-start]');
    const status = scan.querySelector('[data-invoice-scan-status]');
    const dialog = scan.querySelector('[data-invoice-scan-dialog]');
    const dialogStatus = scan.querySelector('[data-invoice-scan-dialog-status]');
    const video = scan.querySelector('[data-invoice-scan-video]');
    const target = scan.dataset.invoiceScanTarget ? document.getElementById(scan.dataset.invoiceScanTarget) : null;
    let active = null;
    let decoderLoad;

    const stopTracks = stream => stream?.getTracks().forEach(track => track.stop());
    const stopVideo = session => {
        clearTimeout(session.frame);
        stopTracks(session.stream);
        session.stream = null;
        video.pause();
        video.srcObject = null;
        video.hidden = true;
        session.reader?.reset();
        session.reader = null;
    };
    const finish = (session, message = '') => {
        if (active !== session) return;
        active = null;
        clearTimeout(session.expiry);
        session.request.abort();
        stopVideo(session);
        if (dialog.open) dialog.close();
        start.disabled = false;
        status.textContent = message;
        if (!document.hidden) start.focus({ preventScroll: true });
    };
    const loadDecoder = () => {
        if (window.ZXing?.BrowserMultiFormatReader) return Promise.resolve(window.ZXing);
        return decoderLoad ??= new Promise((resolve, reject) => {
            const script = document.createElement('script');
            const url = new URL(scan.dataset.decoder, location.href);
            if (url.origin !== location.origin) {
                reject(new Error('Le lecteur de codes doit être chargé depuis Afree-ERP.'));
                return;
            }
            script.src = url.href;
            script.onload = () => window.ZXing?.BrowserMultiFormatReader
                ? resolve(window.ZXing)
                : reject(new Error('Le lecteur de codes n’est pas disponible.'));
            script.onerror = () => reject(new Error('Le lecteur de codes ne se charge pas. Réessayez.'));
            document.head.append(script);
        }).catch(error => {
            decoderLoad = undefined;
            throw error;
        });
    };

    const findAndAdd = async (session, code) => {
        if (!code || code.length > 80 || /[\u0000-\u001f\u007f]/.test(code)) {
            throw new Error('Ce code ne correspond pas à un identifiant article accepté.');
        }
        if (target) {
            const form = target.form;
            const exact = form?.querySelector('[data-catalog-exact-barcode]');
            target.value = code;
            target.dispatchEvent(new Event('input', { bubbles: true }));
            if (exact) {
                exact.value = code;
                exact.disabled = false;
            }
            finish(session, exact ? 'Code-barres détecté. Recherche dans le Catalogue…' : 'Code-barres renseigné. Vous pouvez enregistrer la fiche.');
            if (exact) form.requestSubmit();
            else target.focus({ preventScroll: true });
            return;
        }
        const url = new URL(scan.dataset.lookup, location.href);
        if (url.origin !== location.origin) throw new Error('Adresse du Catalogue invalide.');
        url.searchParams.set('counter', '1');
        url.searchParams.set('code', code);

        let response;
        try {
            response = await fetch(url, {
                headers: { Accept: 'application/json' }, credentials: 'same-origin',
                signal: session.request.signal, cache: 'no-store',
            });
        } catch {
            if (active !== session) return;
            throw new Error('Impossible de joindre le Catalogue. Réessayez ou choisissez l’article dans la liste.');
        }
        const result = await response.json().catch(() => null);
        if (active !== session) return;
        if (!response.ok || !result?.data?.id) {
            const errors = {
                403: 'Vous n’avez pas accès au Catalogue pour cette facture.',
                404: /^\d{4,14}$/.test(code)
                    ? 'Code lu : ' + code + '. Vérifiez qu’il est enregistré sur un article actif dans le Catalogue.'
                    : 'Code lu mais absent des articles actifs du Catalogue. Vérifiez la fiche de l’article.',
                422: 'Ce code ne peut pas être utilisé pour cette facture.',
                429: 'Trop de scans successifs. Patientez un instant et réessayez.',
            };
            throw new Error(errors[response.status] ?? 'Impossible de trouver cet article dans le Catalogue.');
        }
        const product = result.data;
        const used = !document.dispatchEvent(new CustomEvent('afree:invoice-catalog-product', {
            detail: product, cancelable: true,
        }));
        if (!used) throw new Error('Le panier n’a pas accepté cet article. Vérifiez les quantités et la limite de lignes.');
        finish(session, product.name + ' ajouté à la facture.');
    };

    const readCode = async (session, code) => {
        if (active !== session || session.resolving) return;
        session.resolving = true;
        // Stop capturing as soon as a readable code arrives, before the network request.
        stopVideo(session);
        dialogStatus.textContent = 'Code détecté. Recherche de l’article…';
        try { await findAndAdd(session, code); }
        catch (error) { finish(session, error.message); }
    };

    const scanFrame = session => {
        if (active !== session || session.resolving) return;
        if (video.readyState >= 2 && video.videoWidth > 0) {
            const lib = session.lib;
            const missed = error => error instanceof lib.NotFoundException
                || error instanceof lib.ChecksumException || error instanceof lib.FormatException;
            try {
                let result;
                try { result = session.reader.decode(video); }
                catch (error) { if (!missed(error)) throw error; }
                if (!result && session.frameCount++ % 3 === 0) {
                    const canvas = session.linearCanvas;
                    if (canvas.width !== video.videoWidth) canvas.width = video.videoWidth;
                    if (canvas.height !== video.videoHeight) canvas.height = video.videoHeight;
                    canvas.getContext('2d', { willReadFrequently: true }).drawImage(video, 0, 0);
                    // Do not inherit the fast reader's alternate frame inversion.
                    const source = new lib.HTMLCanvasElementLuminanceSource(canvas);
                    const bitmap = new lib.BinaryBitmap(new lib.HybridBinarizer(source));
                    try { result = session.linear.decode(bitmap, session.linearHints); }
                    catch (error) {
                        if (!missed(error) && !(error instanceof lib.UnsupportedOperationException)) throw error;
                    }
                }
                const code = result?.getText()?.trim();
                if (code) {
                    void readCode(session, code);
                    return;
                }
            } catch {
                finish(session, 'La caméra ne peut pas lire les codes. Réessayez ou choisissez l’article dans la liste.');
                return;
            }
        }
        session.frame = setTimeout(() => scanFrame(session), 240);
    };

    const errorFromCamera = error => ({
        NotAllowedError: 'Accès à la caméra refusé. Autorisez-la dans les réglages du navigateur, puis réessayez.',
        SecurityError: 'Ce navigateur ne permet pas l’accès à la caméra sur cette page.',
        NotFoundError: 'Aucune caméra détectée. Vous pouvez choisir l’article dans la liste.',
        OverconstrainedError: 'Aucune caméra compatible n’est disponible.',
        NotReadableError: 'La caméra est inaccessible ou utilisée par une autre application.',
        AbortError: 'La caméra n’a pas pu démarrer. Réessayez.',
    }[error?.name] ?? 'Impossible de démarrer la caméra. Réessayez ou choisissez l’article dans la liste.');

    if (target?.id === 'catalog-create-barcode') {
        // Keyboard-emulating USB readers often append Enter. Do not save the form.
        target.addEventListener('keydown', event => {
            if (event.key === 'Enter') event.preventDefault();
        });
    }
    start.addEventListener('click', async () => {
        if (active) return;
        status.textContent = '';
        if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia) {
            status.textContent = 'La caméra nécessite une adresse HTTPS ou localhost (127.0.0.1).';
            return;
        }
        const session = { request: new AbortController(), stream: null, reader: null, frameCount: 0 };
        active = session;
        start.disabled = true;
        dialogStatus.textContent = 'Autorisez la caméra si le navigateur le demande…';
        dialog.showModal();
        session.expiry = setTimeout(() => finish(session, 'Le scan a expiré. Rouvrez la caméra pour réessayer.'), 45000);

        // If the user has closed the dialog while permission was pending, release
        // any stream as soon as the browser eventually resolves getUserMedia.
        try {
            const stream = await navigator.mediaDevices.getUserMedia({
                video: { facingMode: { ideal: 'environment' }, width: { ideal: 960, max: 1280 }, height: { ideal: 720, max: 960 } },
                audio: false,
            });
            if (active !== session) { stopTracks(stream); return; }
            session.stream = stream;
            stream.getVideoTracks().forEach(track => track.addEventListener('ended', () => {
                if (!session.resolving) finish(session, 'La caméra a été déconnectée. Vous pouvez relancer le scan.');
            }, { once: true }));
        } catch (error) {
            finish(session, errorFromCamera(error));
            return;
        }

        try {
            const lib = await loadDecoder();
            if (active !== session) return;
            session.lib = lib;
            const formats = [
                lib.BarcodeFormat.EAN_13, lib.BarcodeFormat.EAN_8, lib.BarcodeFormat.UPC_A, lib.BarcodeFormat.UPC_E,
                lib.BarcodeFormat.CODE_128, lib.BarcodeFormat.CODE_39, lib.BarcodeFormat.ITF,
            ];
            session.reader = new lib.BrowserMultiFormatReader(
                new Map([[lib.DecodeHintType.POSSIBLE_FORMATS, [lib.BarcodeFormat.QR_CODE, ...formats]]]),
            );
            // Keep the fast path used for centred codes, and use the wider 1D
            // reader only after a miss. It also checks codes turned by 90 degrees.
            session.linearHints = new Map([
                [lib.DecodeHintType.POSSIBLE_FORMATS, formats], [lib.DecodeHintType.TRY_HARDER, true],
            ]);
            session.linear = new lib.MultiFormatOneDReader(session.linearHints);
            session.linearCanvas = document.createElement('canvas');
            video.srcObject = session.stream;
            video.hidden = false;
            await video.play();
            if (active !== session) return;
            dialogStatus.textContent = 'Caméra active. Gardez le code entier dans l’image, en bonne lumière, le temps que la caméra fasse la mise au point.';
            scanFrame(session);
        } catch (error) {
            finish(session, error.message || 'Impossible de lire la caméra.');
        }
    });
    dialog.querySelector('[data-invoice-scan-close]').addEventListener('click', () => {
        if (active) finish(active, 'Caméra fermée.');
    });
    dialog.addEventListener('cancel', event => {
        event.preventDefault();
        if (active) finish(active, 'Caméra fermée.');
    });
    dialog.addEventListener('close', () => {
        if (!dialog.open && active) finish(active, 'Caméra fermée.');
    });
    window.addEventListener('pagehide', () => { if (active) finish(active); });
    document.addEventListener('visibilitychange', () => {
        if (document.hidden && active) finish(active, 'Caméra fermée.');
    });

    start.hidden = false;
})();
