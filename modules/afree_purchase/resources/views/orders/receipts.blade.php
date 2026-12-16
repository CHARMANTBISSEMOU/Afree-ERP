@extends('afree::layouts.app')
@section('page_title', 'Réceptions · Afree-ERP')
@section('content')
<section class="container py-4"><nav><a href="{{ route('purchase.orders.index') }}">Commandes</a> · <a href="{{ route('purchase.approvals.index') }}">Approbations</a></nav><h1 class="my-4">Commandes à réceptionner</h1>@include('purchase::orders.receipt-notice')@if($orders->isEmpty())<p class="border rounded p-4">Aucune commande ouverte ne reste à réceptionner.</p>@else<table class="table"><thead><tr><th>Commande</th><th>Fournisseur</th><th>État</th><th></th></tr></thead><tbody>@foreach($orders as $order)<tr><td>{{ $order->reference }}</td><td>{{ $order->supplier_name_snapshot }}</td><td>{{ __('purchase::purchase.status_'.$order->status->value) }}</td><td><a href="{{ route('purchase.orders.show', $order->id) }}">Enregistrer une réception</a></td></tr>@endforeach</tbody></table>{{ $orders->links() }}@endif</section>
@endsection
