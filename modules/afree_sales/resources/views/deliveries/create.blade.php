@extends('afree::layouts.app')

@section('content')
<div class="container-fluid py-4">
    <div class="mb-4">
        <h1 class="h3">Créer un bon de livraison</h1>
        <p class="text-muted">Commande : {{ $order->number }}</p>
        <p>Indiquez uniquement les quantités livrées maintenant. Ce que vous ne livrez pas reste sur la commande.</p>
    </div>

    @if ($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST"
          action="{{ route('sales.deliveries.store', $order->id) }}">
        @csrf
        <input type="hidden" name="idempotency_key" value="{{ $idempotencyKey }}">

        <div class="card mb-4">
            <div class="card-header">Quantités à livrer</div>
            <div class="card-body table-responsive">
                <table class="table table-hover align-middle">
                    <thead>
                        <tr>
                            <th>Référence</th>
                            <th>Désignation</th>
                            <th>Commandée</th>
                            <th>Déjà livrée</th>
                            <th>Restante</th>
                            <th>À livrer maintenant</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($lines as $item)
                            <tr>
                                <td>{{ $item->line->sku }}</td>
                                <td>{{ $item->line->label }}</td>
                                <td>{{ $item->line->quantity }}</td>
                                <td>{{ $item->delivered }}</td>
                                <td>{{ $item->remaining }}</td>
                                <td>
                                    <input
                                        class="form-control"
                                        type="number"
                                        name="quantities[{{ $item->line->lineId }}]"
                                        min="0"
                                        max="{{ $item->remaining }}"
                                        step="0.0001"
                                        value="{{ old('quantities.'.$item->line->lineId) }}"
                                    >
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-body">
                <label for="notes" class="form-label">Observations</label>
                <textarea
                    id="notes"
                    name="notes"
                    class="form-control"
                    rows="3"
                    maxlength="2000"
                >{{ old('notes') }}</textarea>
            </div>
        </div>

        <button type="submit" class="btn btn-primary">
            Enregistrer le bon de livraison
        </button>
        <a href="{{ route('sales.deliveries.index') }}"
           class="btn btn-outline-secondary">
            Annuler
        </a>
    </form>
</div>
@endsection
