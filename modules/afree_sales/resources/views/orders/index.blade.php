@extends('sales::frame')
@section('sales')
<div class="pagehead">
    <div>
        <h1>Commandes</h1>
        <p>Retrouvez vos commandes, leur statut et leur montant.</p>
    </div>
</div>

<form class="paper" method="get" action="{{ route('sales.orders.index') }}" style="display:flex;gap:.75rem;align-items:end;flex-wrap:wrap">
    <label>Statut
        <select name="status">
            <option value="">Tous</option>
            @foreach(['draft'=>'Brouillon','validated'=>'Validée','cancelled'=>'Annulée','partially_delivered'=>'Partiellement livrée','delivered'=>'Livrée'] as $key=>$label)
                <option value="{{ $key }}" @selected(($filters['status'] ?? '') === $key)>{{ $label }}</option>
            @endforeach
        </select>
    </label>
    <button type="submit" class="btn">Filtrer</button>
    <a class="btn secondary" href="{{ route('sales.orders.index') }}">Réinitialiser</a>
</form>

<div class="paper" style="margin-top:1rem;overflow-x:auto">
<table>
    <thead><tr><th>N°</th><th>Client</th><th>Date</th><th>Statut</th><th style="text-align:right">Total TTC</th><th></th></tr></thead>
    <tbody>
    @forelse($orders as $order)
        <tr>
            <td><strong>{{ $order->number }}</strong></td>
            <td>{{ $order->customer_name }}</td>
            <td>{{ \Carbon\Carbon::parse($order->created_at)->format('d/m/Y') }}</td>
            <td><span class="badge">{{ $order->status }}</span></td>
            <td style="text-align:right">{{ number_format((float) $order->total_incl_tax, 0, ',', ' ') }} {{ $order->currency }}</td>
            <td><a class="btn secondary" href="{{ route('sales.orders.show', $order->id) }}">Ouvrir</a></td>
        </tr>
    @empty
        <tr><td colspan="6">Aucune commande pour le moment. Convertissez un devis accepté pour en créer une.</td></tr>
    @endforelse
    </tbody>
</table>
</div>
@endsection
