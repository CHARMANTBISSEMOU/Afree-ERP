<div data-invoice-scan data-lookup="{{ route('billing.invoices.catalog-article') }}"
     data-decoder="{{ asset('vendor/zxing-0.21.3/zxing.min.js') }}">
    <button type="button" class="btn secondary" data-invoice-scan-start aria-haspopup="dialog"
            aria-controls="invoice-scan-dialog" hidden>
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false">
            <path d="M3 7h4l2-3h6l2 3h4v13H3z"/><circle cx="12" cy="13" r="3.5"/>
        </svg>
        Scanner avec la caméra
    </button>
    <p role="status" aria-live="polite" data-invoice-scan-status></p>
    @include('afree::components.barcode-camera', ['id' => 'invoice-scan-dialog', 'title' => 'Scanner un article'])
</div>
