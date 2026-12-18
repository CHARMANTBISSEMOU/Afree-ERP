@extends('afree::layouts.app')

@section('content')
<div class="container-fluid py-4">
    <header class="pagehead">
        <div style="min-width:0">
            <h1 style="overflow-wrap:anywhere">Bon de livraison {{ $delivery->delivery_number }}</h1>
            <p class="text-muted mb-0">Détail des quantités livrées.</p>
        </div>
        <div class="buttons">
            <a href="{{ route('sales.deliveries.pdf', $delivery->id) }}" class="btn">Télécharger le bon PDF</a>
            <a href="{{ route('sales.deliveries.index') }}" class="btn secondary">Retour à la liste</a>
        </div>
    </header>

    <section class="card mb-4" aria-labelledby="delivery-next-title">
        <div class="card-body">
            <h2 class="h5" id="delivery-next-title">Suite de la livraison</h2>
            @if($invoice !== null)
                <p>{{ $invoice->status === 'draft'
                    ? 'Cette livraison a créé un brouillon. Ouvrez-le pour vérifier la facture avant son émission.'
                    : 'Une facture est liée à ce bon. Ouvrez-la pour consulter son état.' }}</p>
                <a class="btn btn-primary" href="{{ route('billing.invoices.show', ['invoice' => $invoice->id]) }}">
                    {{ $invoice->number ? 'Voir la facture '.$invoice->number : ($invoice->status === 'draft' ? 'Ouvrir le brouillon de facture' : 'Voir la facture sans numéro') }}
                </a>
            @else
                <p class="mb-0">Les quantités livrées sont enregistrées. Retrouvez la commande ci-dessous pour suivre le reste à livrer.</p>
            @endif
        </div>
    </section>

    <div class="card mb-4">
        <div class="card-body">
            <dl class="row mb-0">
                <dt class="col-sm-3">Commande</dt>
                <dd class="col-sm-9">
                    @if($sourceOrder)<a href="{{ route('sales.orders.show', $sourceOrder->id) }}">{{ $sourceOrder->number }}</a>@else — @endif
                </dd>

                <dt class="col-sm-3">Client</dt>
                <dd class="col-sm-9">{{ $sourceOrder?->customer_name ?? '—' }}</dd>

                <dt class="col-sm-3">Date</dt>
                <dd class="col-sm-9">{{ $delivery->delivered_at }}</dd>

                <dt class="col-sm-3">Notes</dt>
                <dd class="col-sm-9" style="overflow-wrap:anywhere">{{ $delivery->notes ?: '—' }}</dd>
            </dl>
        </div>
    </div>

    <div class="card">
        <div class="card-header">Articles livrés</div>
        <div class="card-body">
            @if($lines->isEmpty())
                <p class="text-muted mb-0">Aucune ligne enregistrée pour ce bon.</p>
            @else
                <div class="document-list" role="region" aria-label="Articles livrés" tabindex="0">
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
