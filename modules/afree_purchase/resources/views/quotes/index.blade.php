@extends('afree::layouts.app')
@section('page_title', 'Demandes de prix · Afree-ERP')
@section('content')
<section class="container py-4">
    <nav aria-label="Achats"><a href="{{ route('purchase.orders.index') }}">Commandes</a> · <a href="{{ route('purchase.reorder.index') }}">Réapprovisionnement</a></nav>
    <header class="d-flex align-items-center justify-content-between my-4">
        <h1>Demandes de prix</h1>
        @if ($canCreate)<a class="btn btn-primary" href="{{ route('purchase.quotes.create') }}">Créer une demande</a>@endif
    </header>
    @if ($quotes->isEmpty())
        <p>Aucune demande de prix pour cette organisation.</p>
    @else
        <div class="table-responsive">
            <table class="table table-striped">
                <thead><tr><th>Demande</th><th>Date</th><th>Réponses reçues</th><th>État</th></tr></thead>
                <tbody>
                @foreach ($quotes as $quote)
                    <tr><td><a href="{{ route('purchase.quotes.show', $quote->id) }}">{{ $quote->title }}</a></td><td>{{ $quote->created_at->format('d/m/Y') }}</td><td>{{ count($quote->offers) }} / {{ count($quote->suppliers) }}</td><td>{{ $quote->purchase_order_id ? 'Convertie' : 'Ouverte' }}</td></tr>
                @endforeach
                </tbody>
            </table>
        </div>
        {{ $quotes->links() }}
    @endif
</section>
@endsection
