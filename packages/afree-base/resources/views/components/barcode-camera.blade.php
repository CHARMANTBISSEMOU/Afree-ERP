<dialog id="{{ $id }}" data-invoice-scan-dialog aria-labelledby="{{ $id }}-title" aria-describedby="{{ $id }}-guide">
    <h2 id="{{ $id }}-title">{{ $title }}</h2>
    <p id="{{ $id }}-guide">Placez le code entier et ses marges dans le cadre. Le scan est automatique ; vous pouvez aussi lancer une tentative.</p>
    <div class="invoice-scan-preview" data-invoice-scan-preview data-scan-state="starting">
        <video data-invoice-scan-video autoplay muted playsinline aria-label="Aperçu caméra" hidden></video>
        <div class="invoice-scan-guide" aria-hidden="true"><span></span></div>
    </div>
    <p class="invoice-scan-dialog-status" role="status" aria-live="polite" data-invoice-scan-dialog-status></p>
    <label data-invoice-scan-camera-picker hidden>
        Caméra
        <select data-invoice-scan-camera aria-label="Caméra à utiliser"></select>
    </label>
    <div class="invoice-scan-actions">
        <button type="button" class="btn" data-invoice-scan-trigger disabled>Scanner maintenant</button>
        <button type="button" class="btn secondary" data-invoice-scan-close autofocus>Fermer la caméra</button>
    </div>
</dialog>
@once
    @push('afree_head')
        <link rel="stylesheet" href="{{ asset('css/billing-invoice-scan.css') }}?v=4">
        <script src="{{ asset('js/billing-invoice-scan.js') }}?v=4" defer></script>
    @endpush
@endonce
