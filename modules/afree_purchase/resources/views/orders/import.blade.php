@extends('afree::layouts.app')
@section('page_title', 'Importer des commandes · Afree-ERP')
@section('content')
<section class="container py-4">
    <a href="{{ route('purchase.orders.index') }}">← Commandes fournisseurs</a>
    <header class="my-4">
        <h1>Importer des commandes CSV</h1>
        <p>Chaque référence d’import rassemble les lignes d’un seul brouillon. Aucun achat n’est approuvé ni réceptionné.</p>
    </header>
    <p>Utilisez les références de vos fournisseurs et de vos articles existants. Ne réutilisez pas une référence d’import déjà traitée.</p>
    <p><a href="{{ route('purchase.orders.csv.template') }}">Télécharger le modèle CSV</a> (UTF-8, 1 000 lignes maximum).</p>
    @if ($errors->any())
        <ul class="alert alert-danger" role="alert">@foreach ($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>
    @endif
    <form method="post" action="{{ route('purchase.orders.csv.preview') }}" enctype="multipart/form-data" class="my-4">
        @csrf
        <label for="purchase-csv-file">Fichier CSV</label>
        <input type="file" name="csv" id="purchase-csv-file" accept=".csv,text/csv" required>
        <button type="submit" class="btn btn-primary">Analyser le fichier</button>
    </form>
    @if ($preview)
        <section aria-label="Aperçu de l’import">
            <h2>Aperçu de l’import</h2>
            @if ($preview['errors'])
                <p>Aucune écriture n’a été faite. Corrigez toutes les erreurs pour poursuivre.</p>
                <ul class="alert alert-danger">@foreach ($preview['errors'] as $message)<li>{{ $message }}</li>@endforeach</ul>
            @else
                <p>{{ count($preview['groups']) }} brouillon(s) prêt(s) à créer.</p>
                <table class="table">
                    <thead><tr><th>Référence d’import</th><th>Fournisseur</th><th>Lignes</th><th>Total TTC</th></tr></thead>
                    <tbody>
                    @foreach ($preview['groups'] as $reference => $group)
                        <tr><td>{{ $reference }}</td><td>{{ $group['supplier_name'] }}</td><td>{{ count($group['lines']) }}</td><td>{{ $group['total'] }} {{ $group['currency'] }}</td></tr>
                    @endforeach
                    </tbody>
                </table>
                <form method="post" action="{{ route('purchase.orders.csv.confirm') }}">
                    @csrf
                    <input type="hidden" name="token" value="{{ $token }}">
                    <button type="submit" class="btn btn-primary">Créer les brouillons</button>
                </form>
            @endif
        </section>
    @endif
</section>
@endsection
