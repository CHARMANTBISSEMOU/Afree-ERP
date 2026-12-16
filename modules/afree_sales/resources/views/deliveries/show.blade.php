@extends('afree::layouts.app')

@section('content')
<div class="container-fluid py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h3 mb-1">Bon de livraison {{ $delivery->delivery_number }}</h1>
            <p class="text-muted mb-0">Détail des quantités livrées.</p>
        </div>
        <a href="{{ route('sales.deliveries.index') }}" class="btn btn-outline-secondary">
            Retour à la liste
        </a>
    </div>

    <div class="card mb-4">
        <div class="card-body">
            <dl class="row mb-0">
                <dt class="col-sm-3">Commande</dt>
                <dd class="col-sm-9">{{ $delivery->order_id }}</dd>

                @if($invoice !== null)
                    <dt class="col-sm-3">Facturation</dt>
                    <dd class="col-sm-9">
                        <a href="{{ route('billing.invoices.show', ['invoice' => $invoice->id]) }}">
                            {{ $invoice->number ? 'Voir la facture '.$invoice->number : ($invoice->status === 'draft' ? 'Ouvrir le brouillon de facture' : 'Voir la facture sans numéro') }}
                        </a>
                    </dd>
                @endif

                <dt class="col-sm-3">Client</dt>
                <dd class="col-sm-9">{{ $delivery->customer_id }}</dd>

                <dt class="col-sm-3">Date</dt>
                <dd class="col-sm-9">{{ $delivery->delivered_at }}</dd>

                <dt class="col-sm-3">Notes</dt>
                <dd class="col-sm-9">{{ $delivery->notes ?: '—' }}</dd>
            </dl>
        </div>
    </div>

    <div class="card">
        <div class="card-header">Articles livrés</div>
        <div class="card-body">
            @if($lines->isEmpty())
                <p class="text-muted mb-0">Aucune ligne enregistrée pour ce bon.</p>
            @else
                <div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead>
                            <tr>
                                <th>Référence</th>
                                <th>Désignation</th>
                                <th>Type</th>
                                <th>Unité</th>
                                <th class="text-end">Quantité livrée</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($lines as $line)
                                <tr>
                                    <td>{{ $line->sku }}</td>
                                    <td>{{ $line->label }}</td>
                                    <td>{{ $line->type }}</td>
                                    <td>{{ $line->unit }}</td>
                                    <td class="text-end">{{ $line->quantity }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>
</div>
@endsection
