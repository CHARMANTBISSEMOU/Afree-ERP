@extends('afree::layouts.app')
@section('page_title', 'Nouvelle facture | Afree-ERP')
@push('afree_head')
    <link rel="stylesheet" href="{{ asset('css/afree-billing-pos.css') }}?v=1">
    <script src="{{ asset('js/billing-pos.js') }}?v=1" defer></script>
@endpush
@section('content')
<div class="afree-pos">
    <header class="pagehead">
        <div>
            @if($canReadInvoices)
                <a class="quiet-link" href="{{ route('billing.invoices.index') }}">Toutes les factures</a>
            @endif
            <h1>Nouvelle facture</h1>
            <p>Choisissez les articles du catalogue, puis vérifiez le panier.</p>
        </div>
    </header>

    @if(session('billing_draft_saved'))
        <p class="notice" role="status">Le brouillon a été enregistré.</p>
    @endif
    @if($errors->any())
        <div class="alert danger" role="alert">
            <strong>Le brouillon n’a pas été enregistré.</strong>
            <ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    @if($catalogEnabled && \Illuminate\Support\Facades\Route::has('billing.invoices.catalog-grid'))
    <form method="post" action="{{ route('billing.invoices.store') }}" data-pos-form
          data-pos-grid-url="{{ route('billing.invoices.catalog-grid') }}"
          data-pos-currency="{{ $currency }}" data-pos-precision="{{ \Afree\Billing\Domain\Money::precision($currency) }}"
          data-pos-max="{{ $maxLines }}">
        @csrf
        <input type="hidden" name="counter" value="1">
        <script type="application/json" data-pos-previous>@json($counterLines ?? [])</script>
        <div class="pos-layout">
            <section class="pos-panel" aria-labelledby="pos-products-title">
                <header class="pos-section-head">
                    <h2 id="pos-products-title">Produits</h2>
                    <a class="quiet-link pos-mobile-jump" href="#panier-facture">Voir le panier</a>
                </header>
                <div class="pos-category-bar" role="group" aria-label="Catégories de produits" data-pos-categories></div>
                <div class="pos-tools">
                    <div class="pos-product-search">
                        <label for="pos-search">Rechercher un produit par son nom</label>
                        <input id="pos-search" type="search" maxlength="80" placeholder="Ex. riz, savon" autocomplete="off" data-pos-search>
                    </div>
                    @include('billing::invoices.catalog-scanner')
                </div>
                <p class="pos-message" data-pos-products-status role="status">Chargement du catalogue…</p>
                <ul class="pos-products" data-pos-products role="list" aria-label="Produits disponibles"></ul>
                <div class="buttons pos-pages">
                    <button type="button" class="secondary" data-pos-prev hidden>Page précédente</button>
                    <button type="button" class="secondary" data-pos-next hidden>Page suivante</button>
                </div>
            </section>

            <section class="pos-panel pos-cart-panel" id="panier-facture" aria-labelledby="pos-cart-title">
                <header class="pos-section-head">
                    <h2 id="pos-cart-title">Panier</h2>
                    <span class="pill" data-pos-count>0 article</span>
                </header>
                <label for="customer_id">Client</label>
                @php($selectedCustomer = old('customer_id', \Afree\Billing\Domain\WalkInCustomer::FORM_VALUE))
                <select id="customer_id" name="customer_id" required>
                    <option value="{{ \Afree\Billing\Domain\WalkInCustomer::FORM_VALUE }}" @selected($selectedCustomer === \Afree\Billing\Domain\WalkInCustomer::FORM_VALUE)>Client de passage</option>
                    @if($customers !== [])
                        <optgroup label="Clients enregistrés">
                            @foreach($customers as $customer)
                                <option value="{{ $customer->id }}" @selected($selectedCustomer === $customer->id)>{{ $customer->name }}</option>
                            @endforeach
                        </optgroup>
                    @endif
                </select>
                <p class="pos-empty" data-pos-empty>Le panier est vide. Sélectionnez un produit ou scannez son code avec la caméra.</p>
                <ul class="pos-cart" data-pos-cart role="list" aria-label="Articles du panier"></ul>
                <p class="pos-message" data-pos-cart-status role="status"></p>
                <dl class="pos-totals" data-pos-totals>
                    <div><dt>Sous-total HT</dt><dd data-pos-net>0 {{ $currency }}</dd></div>
                    <div><dt>Taxes</dt><dd data-pos-tax>0 {{ $currency }}</dd></div>
                    <div><dt>Total facture TTC</dt><dd data-pos-total aria-live="polite">0 {{ $currency }}</dd></div>
                </dl>
                <button type="submit" data-pos-submit disabled>Enregistrer le brouillon</button>
            </section>
        </div>
        <noscript><p class="alert">Activez JavaScript pour choisir les produits et utiliser le panier.</p></noscript>
    </form>
    @else
        <p class="alert"><strong>Catalogue indisponible.</strong> Activez-le et vérifiez que votre compte peut consulter les produits pour préparer une facture.</p>
    @endif
</div>
@endsection
