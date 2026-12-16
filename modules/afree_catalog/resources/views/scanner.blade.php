<div data-invoice-scan data-invoice-scan-target="{{ $target }}"
     data-decoder="{{ asset('vendor/zxing-0.21.3/zxing.min.js') }}">
    <button type="button" class="btn secondary" data-invoice-scan-start aria-haspopup="dialog"
            aria-controls="catalog-scanner" hidden>
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false">
            <path d="M3 7h4l2-3h6l2 3h4v13H3z"/><circle cx="12" cy="13" r="3.5"/>
        </svg>
        Scanner avec la caméra
    </button>
    <p data-invoice-scan-status role="status" aria-live="polite"></p>
    @include('afree::components.barcode-camera', ['id' => 'catalog-scanner', 'title' => 'Scanner un code-barres'])
</div>
