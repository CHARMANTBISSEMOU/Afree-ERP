@extends('afree::layouts.app')

@section('content')
<div class="container-fluid py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h3 mb-1">Bons de livraison</h1>
            <p class="text-muted mb-0">Historique des livraisons de votre organisation.</p>
        </div>
    </div>

    <div class="card">
        <div class="card-body">
            @if($deliveries->isEmpty())
                <p class="text-muted mb-0">Aucun bon de livraison enregistré.</p>
            @else
                <div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead>
                            <tr>
                                <th>Numéro</th>
                                <th>Commande</th>
                                <th>Client</th>
                                <th>Date de livraison</th>
                                <th class="text-end">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($deliveries as $delivery)
                                <tr>
                                    <td>{{ $delivery->delivery_number }}</td>
                                    <td>{{ $delivery->order_id }}</td>
                                    <td>{{ $delivery->customer_id }}</td>
                                    <td>{{ $delivery->delivered_at }}</td>
                                    <td class="text-end">
                                        <a class="btn btn-sm btn-outline-primary"
                                           href="{{ route('sales.deliveries.show', $delivery->id) }}">
                                            Consulter
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{ $deliveries->links() }}
            @endif
        </div>
    </div>
</div>
@endsection
