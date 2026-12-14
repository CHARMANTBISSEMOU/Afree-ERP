@extends('afree::layouts.app')

@section('content')
<div class="container-fluid py-4">
    <h1 class="h3 mb-4">Commandes</h1>
    <div class="card">
        <div class="card-body table-responsive">
            @if($orders->isEmpty())
                <p class="text-muted mb-0">Aucune commande. Ouvrez un devis accepté pour créer sa commande.</p>
            @else
                <table class="table table-hover">
                    <thead><tr><th>Numéro</th><th>Client</th><th>État</th><th>Total TTC</th></tr></thead>
                    <tbody>
                        @foreach($orders as $order)
                            <tr>
                                <td><a href="{{ route('sales.orders.show', $order->id) }}">{{ $order->number }}</a></td>
                                <td>{{ $order->customer_name }}</td>
                                <td>{{ __('sales::orders.'.$order->status) }}</td>
                                <td>{{ $order->total }} {{ $order->currency }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                {{ $orders->links() }}
            @endif
        </div>
    </div>
</div>
@endsection
