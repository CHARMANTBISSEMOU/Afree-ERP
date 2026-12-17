<main class="container py-4">
    <nav aria-label="Achats"><a href="{{ route('purchase.orders.index') }}">Commandes</a> · <a href="{{ route('purchase.approvals.index') }}">Approbations</a> · <a href="{{ route('purchase.receipts.index') }}">Réceptions</a>@if ($canManageApprovals) · <a href="{{ route('purchase.approval_rules.index') }}">Règles d’approbation</a>@endif</nav>
    <div class="d-flex gap-3 mt-3"><a href="{{ route('purchase.reorder.index') }}">Réapprovisionnement</a><a href="{{ route('purchase.quotes.index') }}">Demandes de prix</a></div>
    <header class="d-flex justify-content-between align-items-center my-4"><div><h1>Commandes fournisseurs</h1><p>Suivez les commandes, les validations et les réceptions de votre organisation.</p></div>@if ($canCreate)<a class="btn btn-primary" href="{{ route('purchase.orders.create') }}">Créer une commande</a>@endif</header>
    <div class="d-flex flex-wrap gap-2 mb-3">
        @if ($canCreate)
            <a class="btn btn-outline-primary" href="{{ route('purchase.orders.import') }}">Importer des commandes CSV</a>
        @endif
        <a class="btn btn-outline-primary" href="{{ route('purchase.orders.csv.export', request()->only(['supplier_id','status','from','to'])) }}">Exporter les commandes CSV</a>
    </div>
    @if (session()->has('purchase_csv_success'))
        <p role="status" class="alert alert-success">Commandes importées en brouillon : {{ session('purchase_csv_success') }}.</p>
    @endif
    <form method="get" class="row g-3 mb-4" aria-label="Filtres des commandes">
        <label class="col">Fournisseur<select class="form-select" name="supplier_id"><option value="">Tous</option>@foreach ($suppliers as $supplier)<option value="{{ $supplier->id }}" @selected(request('supplier_id') === $supplier->id)>{{ $supplier->name }}</option>@endforeach</select></label>
        <label class="col">État<select class="form-select" name="status"><option value="all">Tous</option>@foreach (['draft'=>'Brouillon','pending_approval'=>'À approuver','open'=>'Ouverte','partially_received'=>'Partiellement reçue','received'=>'Reçue','cancelled'=>'Annulée'] as $value=>$label)<option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>@endforeach</select></label>
        <label class="col">Du <input class="form-control" type="date" name="from" value="{{ request('from') }}"></label><label class="col">Au <input class="form-control" type="date" name="to" value="{{ request('to') }}"></label>
        <div class="col align-self-end"><button class="btn btn-outline-primary">Filtrer</button> <a class="btn btn-link" href="{{ route('purchase.orders.index') }}">Effacer</a></div>
    </form>
    @if ($orders->isEmpty())<section class="border rounded p-4"><h2>Aucune commande</h2><p>Les commandes fournisseurs créées dans cette organisation apparaîtront ici.</p></section>@else
        <div class="table-responsive"><table class="table table-striped"><thead><tr><th>Référence</th><th>Fournisseur</th><th>Date</th><th>État</th><th class="text-end">Total TTC</th><th><span class="visually-hidden">Action</span></th></tr></thead><tbody>@foreach ($orders as $order)<tr><td>{{ $order->reference }}</td><td>{{ $order->supplier_name_snapshot }}</td><td>{{ $order->created_at?->format('d/m/Y') }}</td><td>{{ __('purchase::purchase.status_'.$order->status->value) }}</td><td class="text-end">{{ $order->total_incl_tax }} {{ $order->currency }}</td><td><a href="{{ route('purchase.orders.show', $order->id) }}">Consulter</a></td></tr>@endforeach</tbody></table></div>{{ $orders->links() }}
    @endif
</main>
