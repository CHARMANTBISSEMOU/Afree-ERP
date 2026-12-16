@extends('afree::layouts.app')
@section('page_title', 'Créer une commande · Afree-ERP')
@section('content')
<section class="container py-4">
    <nav><a href="{{ route('purchase.orders.index') }}">Commandes fournisseurs</a> / Nouvelle commande</nav>
    <h1 class="my-4">Nouvelle commande fournisseur</h1>
    @if ($errors->any())
        <div class="alert alert-danger" role="alert">
            <p>La commande n’a pas pu être enregistrée :</p>
            <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif
    @if ($suppliers === [])
        <div class="alert alert-warning" data-purchase-no-supplier>
            @if ($products === [])
                Il faut au moins un fournisseur actif et un article actif pour créer une commande.
            @endif
            {{ $canCreateSupplier ? "Créez le fournisseur depuis ce formulaire." : "Demandez à une personne autorisée d’enregistrer le fournisseur dans Partenaires." }}
        </div>
    @endif
    <div class="alert alert-warning" data-purchase-no-articles @if ($products !== []) hidden @endif>
        Aucun article stockable n’est disponible.
        @if ($canCreateProduct) Utilisez « Créer un article » dans la première ligne.
        @else Demandez à une personne autorisée d’ajouter un article dans Catalogue.
        @endif
    </div>
    <p role="status" aria-live="polite" data-purchase-article-notice></p>
    <form method="post" action="{{ route('purchase.orders.store') }}">@csrf
        <div class="mb-3">
            <label for="supplier_id">Fournisseur</label>
            @if($canCreateSupplier)
                <a id="purchase-new-supplier-link" class="btn btn-outline-primary btn-sm" aria-haspopup="dialog" href="{{ route('partners.suppliers.create') }}" target="_blank" rel="noopener">Créer un fournisseur</a>
            @endif
            <p id="purchase-supplier-notice" role="status"></p>
            <select required class="form-select" id="supplier_id" name="supplier_id">
                <option value="">Choisir</option>
                @foreach ($suppliers as $supplier)<option value="{{ $supplier->id }}" @selected(old('supplier_id') === $supplier->id)>{{ $supplier->name }}</option>@endforeach
            </select>
        </div>
        <div class="mb-3">
            <label for="currency">Devise</label>
            <input required maxlength="3" class="form-control" id="currency" name="currency" value="{{ old('currency', config('purchase.currency', 'XAF')) }}">
        </div>
        <div class="mb-3">
            <label for="expected_delivery_date">Date de livraison souhaitée</label>
            <input class="form-control" id="expected_delivery_date" type="date" name="expected_delivery_date" min="{{ now()->toDateString() }}" value="{{ old('expected_delivery_date') }}">
        </div>
        <h2>Lignes</h2>
        <p>Renseignez la quantité, le prix négocié hors taxe et le taux de taxe en pourcentage (ex. 19.25).</p>
        @for ($i = 0; $i < 5; $i++)
            <fieldset class="border rounded p-3 mb-3">
                <legend class="float-none w-auto px-2">Ligne {{ $i + 1 }}{{ $i === 0 ? ' (obligatoire)' : '' }}</legend>
                <div class="row g-3">
                    <div class="col-md-5">
                        <label for="purchase-article-{{ $i }}">Article</label>
                        <select class="form-select" id="purchase-article-{{ $i }}" data-purchase-article name="lines[{{ $i }}][product_id]" @required($i === 0)>
                            <option value="">Choisir</option>
                            @foreach ($products as $product)
                                <option value="{{ $product->id }}" @selected(old("lines.$i.product_id") === $product->id)>{{ $product->sku }} — {{ $product->name }}</option>
                            @endforeach
                        </select>
                        @if ($canCreateProduct)
                            <button type="button" class="btn btn-link px-0" data-purchase-create-article="purchase-article-{{ $i }}" aria-haspopup="dialog" hidden>Créer un article</button>
                        @endif
                    </div>
                    <label class="col">Quantité
                        <input class="form-control" name="lines[{{ $i }}][ordered_qty]" type="number" step="0.001" min="0.001" value="{{ old("lines.$i.ordered_qty") }}" @required($i === 0)>
                    </label>
                    <label class="col">Prix négocié
                        <input class="form-control" name="lines[{{ $i }}][negotiated_unit_price]" type="number" step="0.01" min="0" value="{{ old("lines.$i.negotiated_unit_price") }}" @required($i === 0)>
                    </label>
                    <label class="col">Taxe (%)
                        <input class="form-control" name="lines[{{ $i }}][tax_rate]" type="number" step="0.0001" min="0" value="{{ old("lines.$i.tax_rate", 0) }}">
                    </label>
                </div>
            </fieldset>
        @endfor
        <button type="submit" class="btn btn-primary" data-purchase-submit
            data-has-supplier="{{ $suppliers === [] ? 'no' : 'yes' }}" @disabled($suppliers === [] || $products === [])>Enregistrer le brouillon</button>
        <a class="btn btn-link" href="{{ route('purchase.orders.index') }}">Retour</a>
    </form>

    @if($canCreateSupplier)
        @include('afree::workflows.quick-partner', [
            'dialogId' => 'purchase-supplier-dialog', 'selectId' => 'supplier_id', 'launcherId' => 'purchase-new-supplier-link',
            'storeUrl' => route('partners.suppliers.store'), 'roleField' => 'is_supplier',
            'title' => 'Créer un fournisseur sans quitter l’achat', 'statusId' => 'purchase-supplier-notice',
            'success' => 'Fournisseur créé et sélectionné dans la commande.',
        ])
    @endif
    @if ($canCreateProduct)
        <dialog class="border rounded p-4" id="purchase-new-article" aria-labelledby="purchase-new-article-title"
            data-products-url="{{ route('catalog.api.products.store') }}"
            data-units-url="{{ route('catalog.api.resources.index', ['resource' => 'units']) }}">
            <h2 id="purchase-new-article-title">Créer un article stockable</h2>
            <p>L’article sera enregistré dans Catalogue et sélectionné sur cette ligne. Votre commande ne sera pas encore enregistrée.</p>
            <form method="post" action="{{ route('catalog.api.products.store') }}">@csrf
                <p class="text-danger" role="alert" data-purchase-article-error hidden></p>
                <label class="d-block mb-3">Nom de l’article
                    <input class="form-control" name="name" required maxlength="160" autofocus>
                </label>
                <label class="d-block mb-3">Référence interne
                    <input class="form-control" name="sku" required maxlength="80">
                </label>
                <label class="d-block mb-3">Unité
                    <select class="form-select" name="unit_id" required><option value="">Chargement des unités…</option></select>
                </label>
                <p data-purchase-unit-notice role="status"></p>
                @if($catalogUnitSettings)
                    <p><a href="{{ $catalogUnitSettings }}" target="_blank" rel="noopener">Gérer les unités du Catalogue</a>
                        <button type="button" class="btn btn-link" data-purchase-refresh-units>Actualiser les unités</button></p>
                @endif
                <button type="submit" class="btn btn-primary" disabled>Créer et sélectionner</button>
                <button type="button" class="btn btn-link" data-purchase-cancel-article>Annuler</button>
            </form>
        </dialog>
    @endif
    @if($canCreateProduct || $canCreateSupplier)
        <script defer src="{{ asset('js/purchase-article-inline.js') }}"></script>
    @endif
</section>
@endsection
