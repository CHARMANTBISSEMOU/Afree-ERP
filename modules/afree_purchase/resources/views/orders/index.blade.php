<div>
    <h1>{{ __('purchase::purchase.orders_title') }}</h1>
    <ul>
        @foreach ($orders as $order)
            <li>{{ $order->reference }} — {{ $order->status->value }} — {{ $order->total_incl_tax }} {{ $order->currency }}</li>
        @endforeach
    </ul>
</div>
