@if (session('purchase_receipt_notice'))
    <p class="alert alert-success" role="status">{{ session('purchase_receipt_notice') }}</p>
@endif
