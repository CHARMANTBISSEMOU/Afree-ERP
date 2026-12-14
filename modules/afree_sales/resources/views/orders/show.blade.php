@extends('sales::frame')
@section('sales')
<div class="pagehead">
    <div>
        <h1>Commande {{ $order->number }}</h1>
        <p>{{ $order->customer_name }} — {{ $order->status }} — {{ number_format((float) $order->total_incl_tax, 0, ',', ' ') }} {{ $order->currency }}</p>
    </div>
    <a class="btn secondary" href="{{ route('sales.orders.index') }}">Retour aux commandes</a>
</div>

@if(session('status'))
    <div class="paper" style="margin-bottom:1rem">{{ session('status') }}</div>
@endif
@if($errors->any())
    <div class="paper" style="margin-bottom:1rem;color:#b91c1c">{{ $errors->first() }}</div>
@endif

<div class="paper" style="margin-bottom:1rem;display:flex;gap:.5rem;flex-wrap:wrap">
    @if($order->status === 'draft')
        <form method="post" action="{{ route('sales.orders.validate', $order->id) }}">@csrf<button class="btn" type="submit">Valider la commande</button></form>
    @endif
    @if(in_array($order->status, ['draft','validated','partially_delivered']))
        <form method="post" action="{{ route('sales.orders.cancel', $order->id) }}" onsubmit="return confirm('Annuler cette commande ?')">@csrf
            <input type="text" name="reason" placeholder="Motif (optionnel)" style="margin-right:.5rem">
            <button class="btn secondary" type="submit">Annuler</button>
        </form>
    @endif
    @if(in_array($order->status, ['validated','partially_delivered']))
        <a class="btn" href="{{ route('sales.deliveries.create', ['order_id' => $order->id]) }}">Enregistrer une livraison</a>
    @endif
</div>

<div class="paper" style="overflow-x:auto">
<table>
    <thead><tr><th>Produit</th><th>Qté</th><th>Livrée</th><th>Prix unit.</th><th style="text-align:right">Total HT</th></tr></thead>
    <tbody>
    @foreach($order->lines as $line)
        <tr>
            <td>{{ $line->label }} <small>({{ $line->sku }})</small></td>
            <td>{{ $line->quantity }} {{ $line->unit_code }}</td>
            <td>{{ $line->delivered_quantity }}</td>
            <td>{{ number_format((float) $line->unit_price, 0, ',', ' ') }}</td>
            <td style="text-align:right">{{ number_format((float) $line->line_total_excl_tax, 0, ',', ' ') }}</td>
        </tr>
    @endforeach
    </tbody>
</table>
<div style="text-align:right;margin-top:1rem">
    <div>HT : {{ number_format((float) $order->total_excl_tax, 0, ',', ' ') }} {{ $order->currency }}</div>
    <div>TVA : {{ number_format((float) $order->tax_total, 0, ',', ' ') }} {{ $order->currency }}</div>
    <strong>TTC : {{ number_format((float) $order->total_incl_tax, 0, ',', ' ') }} {{ $order->currency }}</strong>
</div>
</div>
@endsection
