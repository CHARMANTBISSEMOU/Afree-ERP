@extends('afree::layouts.app')

@section('content')
@include('sales::orders.styles')
<div class="sales-orders">
    <section class="so-hero">
        <div>
            <div class="so-kicker">Espace Ventes</div>
            <h1>Commandes</h1>
            <p>Consultez les commandes issues des devis acceptés et suivez leur avancement.</p>
        </div>
        <span class="so-count">{{ $orders->total() }} commande(s)</span>
    </section>

    <section class="so-panel" aria-labelledby="orders-list-title">
        <div class="so-panel-head">
            <div><h2 id="orders-list-title">Toutes les commandes</h2><p>Ouvrez une commande pour consulter les articles, les montants et les actions disponibles.</p></div>
        </div>
        @if($orders->isEmpty())
            <div class="so-empty">
                <span class="so-empty-icon" aria-hidden="true">▤</span>
                <h3>Aucune commande pour le moment</h3>
                <p>Une commande est créée à partir d’un devis accepté.</p>
                <a class="so-button is-secondary" href="{{ route('sales.quotes.index') }}">Consulter les devis</a>
            </div>
        @else
            <div class="so-table-wrap">
                <table class="so-table">
                    <thead><tr><th scope="col">Commande</th><th scope="col">Client</th><th scope="col">État</th><th scope="col" class="so-number">Total TTC</th></tr></thead>
                    <tbody>
                        @foreach($orders as $order)
                            @php($statusClass = match($order->status) { 'validated' => 'is-info', 'partially_delivered' => 'is-warning', 'delivered' => 'is-success', 'cancelled' => 'is-muted', default => 'is-draft' })
                            <tr>
                                <td><a class="so-order-link" href="{{ route('sales.orders.show', $order->id) }}"><span>{{ $order->number }}</span><small>Ouvrir le détail →</small></a></td>
                                <td>{{ $order->customer_name }}</td>
                                <td><span class="so-status {{ $statusClass }}">{{ __('sales::orders.'.$order->status) }}</span></td>
                                <td class="so-number">{{ $order->total }} <span>{{ $order->currency }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="so-pagination">{{ $orders->links() }}</div>
        @endif
    </section>
</div>
@endsection
