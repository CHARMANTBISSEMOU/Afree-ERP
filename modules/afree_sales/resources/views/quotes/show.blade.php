@extends('afree::layouts.app')
@section('content')
@php($labels = ['draft'=>'Brouillon','sent'=>'Envoyé','accepted'=>'Accepté','rejected'=>'Refusé','expired'=>'Expiré'])
<div class="container py-4">
    <a href="{{ route('sales.quotes.index') }}">Tous les devis</a>
    <h1>Devis {{ $quote->number }}</h1>
    <p>{{ $quote->customer_name }} · {{ $labels[$status] }} · Valable jusqu’au {{ $quote->valid_until }}</p>
    @if(session('success')) <p class="alert alert-success" role="status">{{ session('success') }}</p> @endif
    @if($errors->any()) <ul class="alert alert-danger" role="alert">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul> @endif
    <section class="card mb-3" aria-labelledby="quote-next-title">
        <div class="card-body">
            <h2 class="h5" id="quote-next-title">Suite du devis</h2>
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
    @if($status === 'draft')
        @if($permissions['update']) <a class="btn btn-outline-secondary" href="{{ route('sales.quotes.edit', $quote->id) }}">Modifier</a> @endif
        @if($permissions['send'])
            <form method="POST" class="d-inline" action="{{ route('sales.quotes.send', $quote->id) }}">
                @csrf <button class="btn btn-primary" type="submit">Marquer comme envoyé</button>
            </form>
        @endif
    @elseif($status === 'sent')
        @foreach(['accept' => 'Accepter', 'reject' => 'Refuser'] as $verb => $label)
            @if($permissions[$verb])
                <form method="POST" class="d-inline" action="{{ route('sales.quotes.'.$verb, $quote->id) }}">
                    @csrf <button class="btn btn-outline-primary" type="submit">{{ $label }}</button>
                </form>
            @endif
        @endforeach
    @elseif($status === 'accepted' && $linkedOrder && \Illuminate\Support\Facades\Route::has('sales.orders.show'))
        <a class="btn btn-primary" href="{{ route('sales.orders.show', $linkedOrder->id) }}">Ouvrir la commande {{ $linkedOrder->number }}</a>
    @elseif($status === 'accepted' && $canConvert && \Illuminate\Support\Facades\Route::has('sales.orders.from-quote'))
        <form method="POST" action="{{ route('sales.orders.from-quote', ['quoteId' => $quote->id]) }}">
            @csrf <button class="btn btn-primary" type="submit">Créer la commande</button>
        </form>
    @endif
        </div>
    </section>
    <table class="table">
        <thead><tr><th scope="col">Article</th><th scope="col">Quantité</th><th scope="col">Prix unitaire HT</th><th scope="col">Total TTC</th></tr></thead>
        <tbody>
        @foreach($lines as $line)
            <tr><td>{{ $line->label_snapshot }}</td><td>{{ $line->quantity }} {{ $line->unit_snapshot }}</td><td>{{ $line->unit_price_snapshot }}</td><td>{{ $line->line_total }}</td></tr>
        @endforeach
        </tbody>
    </table>
    <p>HT : {{ $quote->subtotal }} · Taxe : {{ $quote->tax_total }} · <strong>TTC : {{ $quote->total }} {{ $quote->currency }}</strong></p>
    @if($quote->notes)<p>{{ $quote->notes }}</p>@endif
</div>
@endsection
