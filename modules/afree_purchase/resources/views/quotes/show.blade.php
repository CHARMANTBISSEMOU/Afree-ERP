@extends('afree::layouts.app')
@section('page_title', 'Demande de prix · Afree-ERP')
@section('content')
<section class="container py-4">
    <nav aria-label="Achats"><a href="{{ route('purchase.quotes.index') }}">Demandes de prix</a></nav>
    <h1 class="mt-4">{{ $quote->title }}</h1>
    <p>Devise {{ $quote->currency }} · {{ $quote->purchase_order_id ? 'Convertie' : 'Ouverte' }}</p>
    @if ($errors->any())
        <ul class="alert alert-danger">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    @endif
    @if ($quote->purchase_order_id)
        <p><a href="{{ route('purchase.orders.show', $quote->purchase_order_id) }}">Consulter la commande créée</a></p>
    @endif
    <h2>Articles demandés</h2>
    <ul>
        @foreach ($quote->lines as $line)
            <li>{{ $line['sku'] }} · {{ $line['name'] }} — {{ $line['quantity'] }} {{ $line['unit_code'] }}</li>
        @endforeach
    </ul>
    <h2>Réponses fournisseurs</h2>
    @foreach ($quote->suppliers as $supplierId => $supplier)
        @php($offer = $quote->offers[$supplierId] ?? null)
        <section class="border rounded p-3 mb-3">
            <h3>{{ $supplier }}</h3>
            @if ($offer)
                <p>Réponse enregistrée le {{ \Illuminate\Support\Carbon::parse($offer['recorded_at'])->format('d/m/Y') }} · {{ $offer['total_incl_tax'] }} {{ $quote->currency }} TTC
                    @if ($offer['supplier_reference']) · Réf. {{ $offer['supplier_reference'] }} @endif
                    @if ($quote->selected_supplier_id === $supplierId) · Proposition retenue @endif
                </p>
                <ul>
                    @foreach ($offer['prices'] as $productId => $price)
                        <li>{{ $quote->lines[$productId]['name'] }} — {{ $price['unit_price'] }} {{ $quote->currency }} HT / {{ $quote->lines[$productId]['unit_code'] }}, taxe {{ $price['tax_rate'] }} %</li>
                    @endforeach
                </ul>
            @else
                <p>En attente de réponse.</p>
            @endif
            @if ($canCreate && !$quote->purchase_order_id)
                <details class="mb-3">
                    <summary>{{ $offer ? 'Actualiser la réponse' : 'Saisir la réponse reçue' }}</summary>
                    <form method="post" action="{{ route('purchase.quotes.offer', [$quote->id, $supplierId]) }}" class="d-grid gap-2 mt-2">
                        @csrf
                        <label>Référence fournisseur <input class="form-control" name="supplier_reference" value="{{ $offer['supplier_reference'] ?? '' }}" maxlength="150"></label>
                        @foreach ($quote->lines as $productId => $line)
                            <fieldset>
                                <legend class="fs-6">{{ $line['name'] }}</legend>
                                <input type="hidden" name="lines[{{ $loop->index }}][product_id]" value="{{ $productId }}">
                                <label>Prix unitaire HT <input class="form-control" name="lines[{{ $loop->index }}][unit_price]" inputmode="decimal" value="{{ $offer['prices'][$productId]['unit_price'] ?? '' }}" required></label>
                                <label>Taxe en % <input class="form-control" name="lines[{{ $loop->index }}][tax_rate]" inputmode="decimal" value="{{ $offer['prices'][$productId]['tax_rate'] ?? '0' }}"></label>
                            </fieldset>
                        @endforeach
                        <div><button class="btn btn-outline-primary">Enregistrer la réponse</button></div>
                    </form>
                </details>
                @if ($offer)
                    <form method="post" action="{{ route('purchase.quotes.convert', [$quote->id, $supplierId]) }}">
                        @csrf
                        <button class="btn btn-primary">Retenir et créer une commande brouillon</button>
                    </form>
                @endif
            @endif
        </section>
    @endforeach
</section>
@endsection
