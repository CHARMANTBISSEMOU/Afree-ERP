@extends('afree::layouts.app')

@section('content')
<div class="container-fluid py-4">
    <a href="{{ route('sales.orders.index') }}">Toutes les commandes</a>
    <h1 class="h3 mt-3">Commande {{ $order->number }}</h1>
    <p>{{ $order->customer_name }} · {{ __('sales::orders.'.$order->status) }}</p>
    @if(session('success'))
        <p role="status" class="alert alert-success">{{ session('success') }}</p>
    @endif
    @error('commande')
        <p role="alert" class="alert alert-danger">{{ $message }}</p>
    @enderror
    <div class="table-responsive">
        <table class="table">
            <thead><tr><th>Article</th><th>Quantité</th><th>Livrée</th><th>Total TTC</th></tr></thead>
            <tbody>
                @foreach($lines as $line)
                    <tr>
                        <td>{{ $line->label_snapshot }}</td>
                        <td>{{ $line->quantity }} {{ $line->unit_snapshot }}</td>
                        <td>{{ $line->delivered_quantity }}</td>
                        <td>{{ $line->line_total }} {{ $order->currency }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <p><strong>Total TTC : {{ $order->total }} {{ $order->currency }}</strong></p>
    @if($canCancel)
        <form method="POST" action="{{ route('sales.orders.cancel', $order->id) }}">
            @csrf
            <label for="cancel-reason">Motif d’annulation (facultatif)</label>
            <input type="text" id="cancel-reason" name="reason" maxlength="255" value="{{ old('reason') }}">
            @error('reason')<p>{{ $message }}</p>@enderror
            <button type="submit">Annuler la commande</button>
        </form>
    @endif

    @if($canValidate)
        <form method="post" action="{{ route('sales.orders.validate', $order->id) }}">
            @csrf
            <button class="btn btn-primary">Valider et réserver le stock</button>
        </form>
    @elseif($canDeliver && \Illuminate\Support\Facades\Route::has('sales.deliveries.create'))
        <a class="btn btn-primary" href="{{ route('sales.deliveries.create', $order->id) }}">Préparer la livraison</a>
    @endif
</div>
@endsection
