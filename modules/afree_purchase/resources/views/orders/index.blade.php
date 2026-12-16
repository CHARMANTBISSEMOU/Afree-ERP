@extends('afree::layouts.app')
@section('page_title', 'Commandes fournisseurs · Afree-ERP')
@push('afree_head')
<link rel="stylesheet" href="{{ asset('css/afree-purchase-orders.css') }}?v=1">
@endpush
@section('content')
@php
    $filters = request()->only(['supplier_id', 'status', 'from', 'to']);
    $purchaseOrg = request()->attributes->get('organization_id');
    $purchaseModules = app(\Afree\Base\Modules\ModuleLifecycle::class)->activeModuleIds($purchaseOrg);
    $purchaseLinks = collect(app(\Afree\Base\Ui\UiExtensionRegistry::class)->menusFor(
        (int) auth()->id(), $purchaseOrg, $purchaseModules
    ))->where('moduleId', 'afree_purchase')->reject(fn ($menu) => $menu->route === 'purchase.orders.index');
@endphp
<section class="purchase-orders-page">
    <header class="purchase-orders-header">
        <div>
            <h1>Commandes fournisseurs</h1>
            <p>Suivez vos commandes, de la validation à la réception.</p>
        </div>
        @if ($canCreate)
            <a class="btn purchase-orders-create" href="{{ route('purchase.orders.create') }}">Créer une commande</a>
        @endif
    </header>

    @if ($purchaseLinks->isNotEmpty())
        <nav class="purchase-orders-nav" aria-label="Autres activités d’achat">
            @foreach ($purchaseLinks as $menu)
                <a href="{{ $menu->url() }}">{{ $menu->label }}</a>
            @endforeach
        </nav>
    @endif

    @if (session()->has('purchase_csv_success'))
        <p role="status" class="notice">Commandes importées en brouillon : {{ session('purchase_csv_success') }}.</p>
    @endif

    <section class="purchase-orders-card" aria-labelledby="purchase-orders-filters-title">
        <div class="purchase-orders-card-header">
            <h2 id="purchase-orders-filters-title">Filtrer les commandes</h2>
            <div class="purchase-orders-csv" role="group" aria-label="Actions CSV">
                @if ($canCreate)
                    <a class="btn secondary" href="{{ route('purchase.orders.import') }}">Importer des commandes CSV</a>
                @endif
                <a class="btn secondary" href="{{ route('purchase.orders.csv.export', $filters) }}">Exporter les commandes CSV</a>
            </div>
        </div>
        <form method="get" class="purchase-orders-filters" aria-labelledby="purchase-orders-filters-title">
            <label>Fournisseur
                <select name="supplier_id">
                    <option value="">Tous</option>
                    @foreach ($suppliers as $supplier)
                        <option value="{{ $supplier->id }}" @selected(request('supplier_id') === $supplier->id)>{{ $supplier->name }}</option>
                    @endforeach
                </select>
            </label>
            <label>État
                <select name="status">
                    <option value="all">Tous</option>
                    @foreach (['draft'=>'Brouillon','pending_approval'=>'À approuver','open'=>'Ouverte','partially_received'=>'Partiellement reçue','received'=>'Reçue','cancelled'=>'Annulée'] as $value=>$label)
                        <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label>Du <input type="date" name="from" value="{{ request('from') }}"></label>
            <label>Au <input type="date" name="to" value="{{ request('to') }}"></label>
            <div class="purchase-orders-filter-actions">
                <button type="submit">Filtrer</button>
                <a class="btn secondary" href="{{ route('purchase.orders.index') }}">Effacer</a>
            </div>
        </form>
    </section>

    <section class="purchase-orders-card" aria-labelledby="purchase-orders-list-title">
        <h2 id="purchase-orders-list-title">Liste des commandes</h2>
        @if ($orders->isEmpty())
            @if (request()->filled('supplier_id') || request()->filled('from') || request()->filled('to') || (request()->filled('status') && request('status') !== 'all'))
                <h3>Aucune commande ne correspond aux filtres</h3>
                <p>Effacez les filtres pour retrouver toutes vos commandes.</p>
            @else
                <h3>Aucune commande</h3>
                <p>Les commandes fournisseurs créées dans cette organisation apparaîtront ici.</p>
            @endif
        @else
            <div class="purchase-orders-table" role="region" aria-label="Tableau des commandes" tabindex="0">
                <table>
                    <thead><tr><th scope="col">Référence</th><th scope="col">Fournisseur</th><th scope="col">Date</th><th scope="col">État</th><th scope="col">Total TTC</th><th scope="col">Action</th></tr></thead>
                    <tbody>
                        @foreach ($orders as $order)
                            <tr>
                                <th scope="row">{{ $order->reference }}</th>
                                <td>{{ $order->supplier_name_snapshot }}</td>
                                <td>{{ $order->created_at?->format('d/m/Y') }}</td>
                                <td>{{ __('purchase::purchase.status_'.$order->status->value) }}</td>
                                <td class="purchase-orders-amount">{{ $order->total_incl_tax }} {{ $order->currency }}</td>
                                <td><a href="{{ route('purchase.orders.show', $order->id) }}" aria-label="Consulter la commande {{ $order->reference }}">Consulter</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{ $orders->links() }}
        @endif
    </section>
</section>
@endsection
