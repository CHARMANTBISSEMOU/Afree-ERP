(() => {
    'use strict';
    const scan = document.querySelector('[data-invoice-scan]');
    if (!scan) return;

    const start = scan.querySelector('[data-invoice-scan-start]');
    const status = scan.querySelector('[data-invoice-scan-status]');
    const dialog = scan.querySelector('[data-invoice-scan-dialog]');
    const dialogStatus = scan.querySelector('[data-invoice-scan-dialog-status]');
    const video = scan.querySelector('[data-invoice-scan-video]');
    const preview = scan.querySelector('[data-invoice-scan-preview]');
    const trigger = scan.querySelector('[data-invoice-scan-trigger]');
    const picker = scan.querySelector('[data-invoice-scan-camera-picker]');
    const camera = scan.querySelector('[data-invoice-scan-camera]');
    const target = scan.dataset.invoiceScanTarget ? document.getElementById(scan.dataset.invoiceScanTarget) : null;
    let active = null;
    let decoderLoad;
    let chosenCamera = '';

    const feedback = (state, message) => {
        preview.dataset.scanState = state;
        if (dialogStatus.textContent !== message) dialogStatus.textContent = message;
    };
    const codeLabel = code => code.length <= 32 ? code : code.slice(0, 29) + '…';
    const updateAspect = () => {
        if (video.videoWidth && video.videoHeight) {
            preview.style.setProperty('--scan-aspect', String(video.videoWidth / video.videoHeight));
        }
    };
    video.addEventListener('resize', updateAspect);
    video.addEventListener('loadedmetadata', updateAspect);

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
        clearTimeout(session.confirmation);
        session.request.abort();
        trigger.disabled = true;
        picker.hidden = true;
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
            finish(session, exact ? 'Code détecté : ' + codeLabel(code) + '. Recherche dans le Catalogue…'
                : 'Code-barres renseigné. Code lu : ' + codeLabel(code) + '. Vous pouvez enregistrer la fiche.');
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
        finish(session, product.name + ' ajouté à la facture. Code lu : ' + codeLabel(code) + '.');
    };

    const readCode = async (session, code) => {
        if (active !== session || session.resolving) return;
        session.resolving = true;
        // Stop the webcam immediately; the detected result remains visible.
        stopVideo(session);
        trigger.disabled = true;
        picker.hidden = true;
        feedback('found', 'Code détecté : ' + codeLabel(code) + (target ? '.' : '. Recherche de l’article…'));
        session.confirmation = setTimeout(async () => {
            if (active !== session) return;
            try { await findAndAdd(session, code); }
            catch (error) { finish(session, error.message); }
        }, 380);
    };

    const rectangle = () => [
        Math.round(video.videoWidth * .09), Math.round(video.videoHeight * .23),
        Math.round(video.videoWidth * .82), Math.round(video.videoHeight * .54),
    ];
    const bitmapFor = (session, canvas, x, y, width, height) => {
        if (canvas.width !== width) canvas.width = width;
        if (canvas.height !== height) canvas.height = height;
        canvas.getContext('2d', { willReadFrequently: true }).drawImage(video, x, y, width, height, 0, 0, width, height);
        const source = new session.lib.HTMLCanvasElementLuminanceSource(canvas);
        return new session.lib.BinaryBitmap(new session.lib.HybridBinarizer(source));
    };
    const tryRead = (lib, read) => {
        try { return read(); }
        catch (error) {
            if (!(error instanceof lib.NotFoundException || error instanceof lib.ChecksumException
                || error instanceof lib.FormatException || error instanceof lib.UnsupportedOperationException)) throw error;
            return null;
        }
    };
    const scanFrame = session => {
        if (active !== session || session.resolving) return;
        if (video.readyState >= 2 && video.videoWidth > 0 && video.videoHeight > 0) {
            const lib = session.lib;
            const thorough = Boolean(session.manualUntil) || session.frameCount++ % 3 === 0;
            try {
                // Prioritize the area shown by the guide, without losing the full-frame fallback.
                const focused = bitmapFor(session, session.focusCanvas, ...rectangle());
                let result = tryRead(lib, () => session.reader.decodeBitmap(focused));
                if (!result && thorough) result = tryRead(lib, () => session.linear.decode(focused, session.linearHints));
                if (!result) result = tryRead(lib, () => session.reader.decode(video));
                if (!result && thorough) {
                    const full = bitmapFor(session, session.linearCanvas, 0, 0, video.videoWidth, video.videoHeight);
                    result = tryRead(lib, () => session.linear.decode(full, session.linearHints));
                }
                const code = result?.getText()?.trim();
                if (code) {
                    void readCode(session, code);
                    return;
                }
            } catch {
                finish(session, 'Le lecteur ne peut pas analyser l’image de la caméra. Fermez-la, puis réessayez.');
                return;
            }
        }
        const now = Date.now();
        if (session.manualUntil && now >= session.manualUntil) {
            session.manualUntil = 0;
            trigger.disabled = false;
            feedback('miss', 'Aucun code lu. Centrez toutes les barres et leurs marges. Si le produit est courbe ou brillant, tournez-le légèrement pour éliminer le reflet, puis réessayez.');
        } else if (!session.manualUntil && !session.autoHint && now - session.startedAt > 3000) {
            session.autoHint = true;
            feedback('seeking', 'Aucun code détecté pour l’instant. Si l’image est nette, cliquez sur Scanner maintenant.');
        }
        session.frame = setTimeout(() => scanFrame(session), 240);
    };

    const armExpiry = session => {
        clearTimeout(session.expiry);
        session.expiry = setTimeout(() => finish(session, 'Le scan a expiré. Aucun résultat reçu. Rouvrez la caméra pour réessayer.'), 45000);
    };
    trigger.addEventListener('click', () => {
        const session = active;
        if (!session || session.resolving || !session.startedAt || session.manualUntil) return;
        session.manualUntil = Date.now() + 2100;
        session.autoHint = true;
        trigger.disabled = true;
        armExpiry(session);
        feedback('reading', 'Lecture en cours… Gardez le code immobile dans le cadre.');
        clearTimeout(session.frame);
        session.frame = setTimeout(() => scanFrame(session), 60);
    });

    const showCameras = async session => {
        try {
            const devices = await navigator.mediaDevices.enumerateDevices();
            if (active !== session || session.resolving) return;
            const inputs = devices.filter(device => device.kind === 'videoinput' && device.deviceId);
            if (inputs.length < 2) return;
            camera.replaceChildren(...inputs.map((device, index) =>
                new Option(device.label || 'Caméra ' + (index + 1), device.deviceId)));
            const id = session.stream?.getVideoTracks()[0]?.getSettings()?.deviceId;
            if (inputs.some(device => device.deviceId === id)) camera.value = id;
            picker.hidden = false;
        } catch {
            // Enumeration is optional. The selected stream can still be used.
        }
    };
    camera.addEventListener('change', () => {
        if (!active || active.resolving) return;
        chosenCamera = camera.value;
        finish(active, 'Changement de caméra…');
        start.click();
    });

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
        const session = { request: new AbortController(), stream: null, reader: null, frameCount: 0, manualUntil: 0 };
        active = session;
        start.disabled = true;
        trigger.disabled = true;
        picker.hidden = true;
        feedback('starting', 'Ouverture de la caméra… Autorisez-la si le navigateur le demande.');
        dialog.showModal();
        armExpiry(session);

        // If the user has closed the dialog while permission was pending, release
        // any stream as soon as the browser eventually resolves getUserMedia.
        try {
            const stream = await navigator.mediaDevices.getUserMedia({
                video: {
                    ...(chosenCamera ? { deviceId: { exact: chosenCamera } } : { facingMode: { ideal: 'environment' } }),
                    width: { ideal: 1280 }, height: { ideal: 720 },
                },
                audio: false,
            });
            if (active !== session) { stopTracks(stream); return; }
            session.stream = stream;
            const track = stream.getVideoTracks()[0];
            // Hardware autofocus is helpful where exposed; fixed-focus webcams still work.
            try {
                if (track?.getCapabilities?.()?.focusMode?.includes('continuous')) {
                    void track.applyConstraints({ advanced: [{ focusMode: 'continuous' }] }).catch(() => {});
                }
            } catch { /* Optional capability. */ }
            stream.getVideoTracks().forEach(track => track.addEventListener('ended', () => {
                if (!session.resolving) finish(session, 'La caméra a été déconnectée. Vous pouvez relancer le scan.');
            }, { once: true }));
        } catch (error) {
            if (active === session) chosenCamera = '';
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
            session.focusCanvas = document.createElement('canvas');
            video.srcObject = session.stream;
            video.hidden = false;
            await video.play();
            if (active !== session) return;
            updateAspect();
            session.startedAt = Date.now();
            trigger.disabled = false;
            feedback('seeking', 'Caméra prête. Visez le code ; vous pouvez aussi cliquer sur Scanner maintenant.');
            void showCameras(session);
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
