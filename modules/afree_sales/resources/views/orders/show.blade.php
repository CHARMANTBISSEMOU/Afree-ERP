@extends('afree::layouts.app')

@section('content')
@include('sales::orders.styles')
@php($statusClass = match($order->status) { 'validated' => 'is-info', 'partially_delivered' => 'is-warning', 'delivered' => 'is-success', 'cancelled' => 'is-muted', default => 'is-draft' })
<div class="sales-orders">
    <nav class="so-breadcrumb" aria-label="Fil d’Ariane"><a href="{{ route('sales.orders.index') }}">Commandes</a><span aria-hidden="true">/</span><span>{{ $order->number }}</span></nav>
    <section class="so-hero so-detail-hero">
        <div>
            <div class="so-kicker">Détail de commande</div>
            <h1>{{ $order->number }}</h1>
            <p>{{ $order->customer_name }}</p>
        </div>
        <span class="so-status {{ $statusClass }}">{{ __('sales::orders.'.$order->status) }}</span>
    </section>

    @if(session('success'))<p role="status" class="so-alert is-success">{{ session('success') }}</p>@endif
    @error('commande')<p role="alert" class="so-alert is-error">{{ $message }}</p>@enderror

    <section class="so-panel so-actions-panel" aria-labelledby="order-actions-title">
        <div class="so-panel-head"><div>
            <h2 id="order-actions-title">Suite de la commande</h2>
            <p>{{ match($order->status) {
                'draft' => $canValidate ? 'Vérifiez les quantités, puis validez. La validation réserve le stock des articles stockables.'
                    : 'La commande est en brouillon, elle doit être validée avant la livraison.',
                'validated' => $canDeliver ? 'Préparez la livraison quand les articles sont prêts. Vous pouvez livrer une partie seulement.'
                    : 'La commande est validée, en attente de livraison.',
                'partially_delivered' => $canDeliver ? 'Une partie a été livrée. Préparez un autre bon pour les quantités restantes.'
                    : 'Une partie a été livrée. Le reste est encore attendu.',
                'delivered' => 'Tout a été livré. Ouvrez un bon de livraison pour retrouver sa facture si elle est disponible.',
                'cancelled' => 'La commande est annulée. Les bons déjà enregistrés restent consultables.',
                default => 'Consultez les détails de cette commande.',
            } }}</p>
        </div></div>
        @if($canValidate || $canDeliver || $sourceQuote || $deliveries->isNotEmpty())
            <div class="so-actions" aria-label="Actions et documents liés">
                @if($canValidate)
                    <form method="post" action="{{ route('sales.orders.validate', $order->id) }}">@csrf<button class="so-button is-primary" type="submit">Valider et réserver le stock</button></form>
                @elseif($canDeliver && \Illuminate\Support\Facades\Route::has('sales.deliveries.create'))
                    <a class="so-button is-primary" href="{{ route('sales.deliveries.create', $order->id) }}">Préparer la livraison</a>
                @endif
                @if($sourceQuote)
                    <a class="so-button" href="{{ route('sales.quotes.show', $sourceQuote->id) }}">Voir le devis {{ $sourceQuote->number }}</a>
                @endif
            </div>
            @if($deliveries->isNotEmpty())
                <h3>Derniers bons de livraison</h3>
                <ul>
                    @foreach($deliveries as $delivery)
                        <li><a href="{{ route('sales.deliveries.show', $delivery->id) }}">{{ $delivery->delivery_number }}</a></li>
                    @endforeach
                </ul>
            @endif
        @endif
    </section>

    <section class="so-summary" aria-label="Résumé de la commande">
        <article class="so-summary-card"><span>Client</span><strong>{{ $order->customer_name }}</strong><small>{{ $order->customer_reference }}</small></article>
        <article class="so-summary-card"><span>État</span><strong><span class="so-status {{ $statusClass }}">{{ __('sales::orders.'.$order->status) }}</span></strong><small>Statut actuel</small></article>
        <article class="so-summary-card"><span>Total TTC</span><strong>{{ $order->total }} {{ $order->currency }}</strong><small>Montant de la commande</small></article>
    </section>

    <section class="so-panel" aria-labelledby="order-lines-title">
        <div class="so-panel-head"><div><h2 id="order-lines-title">Articles commandés</h2><p>Quantités prévues et livrées pour chaque ligne.</p></div></div>
        <div class="so-table-wrap">
            <table class="so-table">
                <thead><tr><th scope="col">Article</th><th scope="col" class="so-number">Commandée</th><th scope="col" class="so-number">Livrée</th><th scope="col" class="so-number">Total TTC</th></tr></thead>
                <tbody>
                    @forelse($lines as $line)
                        <tr><td><span class="so-product-name">{{ $line->label_snapshot }}</span><small class="so-secondary">{{ $line->sku_snapshot }}</small></td><td class="so-number">{{ $line->quantity }} {{ $line->unit_snapshot }}</td><td class="so-number">{{ $line->delivered_quantity }} {{ $line->unit_snapshot }}</td><td class="so-number">{{ $line->line_total }} <span>{{ $order->currency }}</span></td></tr>
                    @empty
                        <tr><td colspan="4" class="so-empty-row">Aucun article dans cette commande.</td></tr>
                    @endforelse
                </tbody>
                <tfoot><tr><th colspan="3">Total TTC</th><th class="so-number">{{ $order->total }} {{ $order->currency }}</th></tr></tfoot>
            </table>
        </div>
    </section>

    @if($canCancel)
        <section class="so-panel so-actions-panel" aria-labelledby="order-cancel-title">
            <div class="so-panel-head"><h2 id="order-cancel-title">Annulation</h2></div>
            <form class="so-cancel-form" method="POST" action="{{ route('sales.orders.cancel', $order->id) }}">
                @csrf
                <label for="cancel-reason">Motif d’annulation (facultatif)</label>
                <input type="text" id="cancel-reason" name="reason" maxlength="255" value="{{ old('reason') }}" placeholder="Indiquez le motif">
                @error('reason')<small class="so-field-error">{{ $message }}</small>@enderror
                <button class="so-button is-danger" type="submit">Annuler la commande</button>
            </form>
        </section>
    @endif
</div>
@endsection
