@extends('afree::layouts.app')
@section('page_title', 'Approbations · Afree-ERP')
@section('content')
<section class="container py-4"><nav><a href="{{ route('purchase.orders.index') }}">Commandes</a> · <a href="{{ route('purchase.receipts.index') }}">Réceptions</a></nav><h1 class="my-4">Approbations à traiter</h1>@if($orders->isEmpty())<p class="border rounded p-4">Aucune commande n’attend votre approbation.</p>@else<table class="table"><thead><tr><th>Commande</th><th>Fournisseur</th><th>Soumise le</th><th>Total</th><th></th></tr></thead><tbody>@foreach($orders as $order)<tr><td>{{ $order->reference }}</td><td>{{ $order->supplier_name_snapshot }}</td><td>{{ $order->submitted_at?->format('d/m/Y') }}</td><td>{{ $order->total_incl_tax }} {{ $order->currency }}</td><td><a href="{{ route('purchase.orders.show', $order->id) }}">Examiner et approuver</a></td></tr>@endforeach</tbody></table>{{ $orders->links() }}@endif</section>
@endsection
