<div data-invoice-scan data-invoice-scan-target="{{ $target }}"
     data-decoder="{{ asset('vendor/zxing-0.21.3/zxing.min.js') }}">
    <button type="button" class="btn secondary" data-invoice-scan-start aria-haspopup="dialog"
            aria-controls="catalog-scanner" hidden>Scanner avec la caméra</button>
    <p data-invoice-scan-status role="status" aria-live="polite"></p>
    <dialog id="catalog-scanner" class="catalog-dialog" data-invoice-scan-dialog
            aria-labelledby="catalog-scanner-title" aria-describedby="catalog-scanner-guide">
        <h2 id="catalog-scanner-title">Scanner un code-barres</h2>
        <p id="catalog-scanner-guide">Présentez le code entier face à la caméra. Vous pouvez aussi le saisir dans le champ.</p>
        <div class="invoice-scan-preview">
            <video data-invoice-scan-video autoplay muted playsinline aria-label="Aperçu caméra" hidden></video>
        </div>
        <p data-invoice-scan-dialog-status role="status" aria-live="polite"></p>
        <button type="button" class="btn secondary" data-invoice-scan-close autofocus>Fermer la caméra</button>
    </dialog>
</div>
@once
    @push('afree_head')
        <link rel="stylesheet" href="{{ asset('css/billing-invoice-scan.css') }}?v=3">
        <script src="{{ asset('js/billing-invoice-scan.js') }}?v=3" defer></script>
    @endpush
@endonce
