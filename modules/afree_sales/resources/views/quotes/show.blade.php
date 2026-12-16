@extends('afree::layouts.app')
@section('page_title', 'Devis '.$quote->number.' · Afree-ERP')
@push('afree_head')
<link rel="stylesheet" href="{{ asset('css/afree-sales-quotes.css') }}?v=1">
@endpush
@section('content')
@php($labels = ['draft'=>'Brouillon','sent'=>'Envoyé','accepted'=>'Accepté','rejected'=>'Refusé','expired'=>'Expiré'])
<div class="sales-quote-page">
    <a class="quote-back" href="{{ route('sales.quotes.index') }}">Tous les devis</a>
    <header class="quote-header">
        <div>
            <span class="quote-status" data-status="{{ $status }}">{{ $labels[$status] }}</span>
            <h1>Devis {{ $quote->number }}</h1>
            <p>{{ $quote->customer_name }} · Valable jusqu’au {{ \Illuminate\Support\Carbon::parse($quote->valid_until)->format('d/m/Y') }}</p>
        </div>
        <div class="quote-actions">
            <a class="btn" href="{{ route('sales.quotes.pdf', $quote->id) }}">Télécharger le devis PDF</a>
            @if($status === 'draft' && $permissions['update'])
                <a class="btn secondary" href="{{ route('sales.quotes.edit', $quote->id) }}">Modifier</a>
            @endif
        </div>
    </header>
    @if(session('success')) <p class="alert alert-success" role="status">{{ session('success') }}</p> @endif
    @if($errors->any()) <ul class="alert alert-danger" role="alert">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul> @endif
    <section class="quote-card" aria-labelledby="quote-next-title">
        <h2 id="quote-next-title">Suite du devis</h2>
        <p>{{ match($status) {
            'draft' => $permissions['send']
                ? 'Transmettez d’abord le devis au client par le canal de votre choix. « Marquer comme envoyé » n’envoie aucun e-mail.'
                : 'Le devis n’est pas encore marqué comme envoyé. Vous pourrez suivre sa réponse ici après transmission.',
            'sent' => ($permissions['accept'] || $permissions['reject'])
                ? 'Attendez la réponse du client, puis enregistrez sa décision.'
                : 'En attente de la décision du client.',
            'accepted' => $linkedOrder
                ? 'Une commande reprend déjà ce devis. Retrouvez-la pour continuer.'
                : ($canConvert ? 'Créez la commande à partir du devis accepté. Cette action ne réserve pas encore le stock.'
                    : 'Le client a accepté le devis. La suite se fait dans les commandes.'),
            'rejected' => 'Le client a refusé le devis. Il ne peut pas devenir une commande.',
            'expired' => 'La date de validité est dépassée. Pour reprendre cette vente, préparez un nouveau devis.',
            default => 'Consultez les informations du devis ci-dessous.',
        } }}</p>
        <div class="quote-actions">
            @if($status === 'draft' && $permissions['send'])
                <form method="POST" action="{{ route('sales.quotes.send', $quote->id) }}">
                    @csrf <button type="submit">Marquer comme envoyé</button>
                </form>
            @elseif($status === 'sent')
                @foreach(['accept' => 'Accepter', 'reject' => 'Refuser'] as $verb => $label)
                    @if($permissions[$verb])
                        <form method="POST" action="{{ route('sales.quotes.'.$verb, $quote->id) }}">
                            @csrf <button @class(['secondary' => $verb === 'reject']) type="submit">{{ $label }}</button>
                        </form>
                    @endif
                @endforeach
            @elseif($status === 'accepted' && $linkedOrder && \Illuminate\Support\Facades\Route::has('sales.orders.show'))
                <a class="btn" href="{{ route('sales.orders.show', $linkedOrder->id) }}">Ouvrir la commande {{ $linkedOrder->number }}</a>
            @elseif($status === 'accepted' && $canConvert && \Illuminate\Support\Facades\Route::has('sales.orders.from-quote'))
                <form method="POST" action="{{ route('sales.orders.from-quote', ['quoteId' => $quote->id]) }}">
                    @csrf <button type="submit">Créer la commande</button>
                </form>
            @endif
        </div>
    </section>
    <section class="quote-card" aria-labelledby="quote-summary-title">
        <h2 id="quote-summary-title">Détail du devis</h2>
        <div class="quote-table" role="region" aria-label="Articles du devis" tabindex="0">
            <table>
                <thead><tr><th scope="col">Article</th><th scope="col">Quantité</th><th scope="col">Prix unitaire HT</th><th scope="col">Total TTC</th></tr></thead>
                <tbody>
                @foreach($lines as $line)
                    <tr>
                        <th scope="row">{{ $line->label_snapshot }}</th>
                        <td>{{ $line->quantity }} {{ $line->unit_snapshot }}</td>
                        <td>{{ $line->unit_price_snapshot }} {{ $quote->currency }}</td>
                        <td>{{ $line->line_total }} {{ $quote->currency }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <dl class="quote-totals">
            <div><dt>Total HT</dt><dd>{{ $quote->subtotal }} {{ $quote->currency }}</dd></div>
            <div><dt>Taxe</dt><dd>{{ $quote->tax_total }} {{ $quote->currency }}</dd></div>
            <div><dt>Total TTC</dt><dd>{{ $quote->total }} {{ $quote->currency }}</dd></div>
        </dl>
        @if($quote->notes)
            <h3>Notes</h3>
            <p class="quote-notes">{{ $quote->notes }}</p>
        @endif
    </section>
</div>
@endsection
