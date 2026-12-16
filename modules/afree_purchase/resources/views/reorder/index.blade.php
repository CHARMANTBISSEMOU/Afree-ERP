@extends('afree::layouts.app')
@section('page_title', 'Réapprovisionnement · Afree-ERP')
@section('content')
<section class="container py-4">
    <nav aria-label="Achats"><a href="{{ route('purchase.orders.index') }}">Commandes</a> · <a href="{{ route('purchase.quotes.index') }}">Demandes de prix</a></nav>
    <h1 class="my-4">Suggestions de réapprovisionnement</h1>
    @isset($unavailable)
        <p class="alert alert-warning">{{ $unavailable }}</p>
    @else
        <p>Quantité proposée = seuil d’alerte − stock disponible. Le disponible tient compte des réservations de l’entrepôt. Les suggestions ne créent aucune commande.</p>
        <form method="get" class="d-flex align-items-end gap-2 mb-4">
            <label>Entrepôt
                <select class="form-select" name="warehouse_id">
                    <option value="">Tous les entrepôts actifs</option>
                    @foreach ($warehouses as $warehouse)
                        <option value="{{ $warehouse->id }}" @selected(request('warehouse_id') === $warehouse->id)>{{ $warehouse->name }}</option>
                    @endforeach
                </select>
            </label>
            <button class="btn btn-outline-primary">Filtrer</button>
        </form>
        @if ($data === [])
            <p>Aucun écart positif sur les alertes reçues pour ces entrepôts.</p>
        @else
            <div class="table-responsive">
                <table class="table table-striped">
                    <thead><tr><th>Article</th><th>Entrepôt</th><th>Disponible</th><th>Seuil</th><th>À réapprovisionner</th><th>Unité</th></tr></thead>
                    <tbody>
                    @foreach ($data as $row)
                        <tr><td>{{ $row['sku'] }} · {{ $row['product_name'] }}</td><td>{{ $row['warehouse_name'] }}</td><td>{{ $row['available_quantity'] }}</td><td>{{ $row['alert_threshold'] }}</td><td>{{ $row['suggested_quantity'] }}</td><td>{{ $row['unit_code'] }}</td></tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    @endisset
</section>
@endsection
