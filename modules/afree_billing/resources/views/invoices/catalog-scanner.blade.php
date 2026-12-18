<div data-invoice-scan data-lookup="{{ route('billing.invoices.catalog-article') }}"
     data-decoder="{{ asset('vendor/zxing-0.21.3/zxing.min.js') }}">
    <button type="button" class="btn secondary" data-invoice-scan-start aria-haspopup="dialog"
            aria-controls="invoice-scan-dialog" hidden>Scanner avec la caméra</button>
    <p role="status" aria-live="polite" data-invoice-scan-status></p>
    <dialog id="invoice-scan-dialog" data-invoice-scan-dialog aria-labelledby="invoice-scan-title"
            aria-describedby="invoice-scan-guide">
        <h2 id="invoice-scan-title">Scanner un article</h2>
        <p id="invoice-scan-guide">Placez le code QR ou le code-barres de l’article face à la caméra.</p>
        <div class="invoice-scan-preview">
            <video data-invoice-scan-video autoplay muted playsinline aria-label="Aperçu caméra" hidden></video>
        </div>
        <p role="status" aria-live="polite" data-invoice-scan-dialog-status></p>
        <button type="button" class="btn secondary" data-invoice-scan-close autofocus>Fermer la caméra</button>
    </dialog>
</div>
@once
    @push('afree_head')
        <link rel="stylesheet" href="{{ asset('css/billing-invoice-scan.css') }}?v=3">
        <script src="{{ asset('js/billing-invoice-scan.js') }}?v=3" defer></script>
    @endpush
@endonce
