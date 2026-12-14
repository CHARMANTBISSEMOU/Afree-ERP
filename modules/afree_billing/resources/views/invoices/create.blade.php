@extends('afree::layouts.app')
@section('page_title', 'Nouvelle facture | Afree-ERP')
@section('content')
@if($canReadInvoices)
    <p><a href="{{ route('billing.invoices.index') }}">← Retour aux factures</a></p>
@endif
<h1>Nouvelle facture</h1>

@if(session('billing_draft_saved'))
    <p role="status">Le brouillon a été enregistré.</p>
@endif

@if($errors->any())
    <ul style="color:#b00020">
        @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
    </ul>
@endif

@if($customers === [])
    <p><strong>Aucun client.</strong> Ajoutez d’abord un client dans Partenaires.</p>
@else
    <form method="post" action="{{ route('billing.invoices.store') }}">
        @csrf
        <label for="customer_id">Client</label>
        <select id="customer_id" name="customer_id" required>
            <option value="">Choisir un client</option>
            @foreach($customers as $customer)
                <option value="{{ $customer->id }}" @selected(old('customer_id') === $customer->id)>{{ $customer->name }}</option>
            @endforeach
        </select>

        @for($i = 0; $i < 3; $i++)
            <fieldset style="margin-top:1rem">
                <legend>Article {{ $i + 1 }}</legend>
                <input name="lines[{{ $i }}][label]" value="{{ old("lines.$i.label") }}" placeholder="Libellé" aria-label="Libellé">
                <input type="number" step="0.001" min="0.001" name="lines[{{ $i }}][quantity]" value="{{ old("lines.$i.quantity") }}" placeholder="Quantité" aria-label="Quantité">
                <input type="number" step="{{ in_array($currency, ['XAF', 'XOF'], true) ? '1' : '0.01' }}" min="0" name="lines[{{ $i }}][unit_price]" value="{{ old("lines.$i.unit_price") }}" placeholder="Prix unitaire ({{ $currency }})" aria-label="Prix unitaire">
                <input type="number" step="0.001" min="0" max="100" name="lines[{{ $i }}][tax_rate]" value="{{ old("lines.$i.tax_rate") }}" placeholder="Taxe %" aria-label="Taxe en %">
            </fieldset>
        @endfor

        <p><button type="submit">Enregistrer le brouillon</button></p>
    </form>
@endif
@endsection
