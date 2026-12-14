@extends('afree::layouts.app')
@section('page_title', 'Factures | Afree-ERP')
@section('content')
<h1>Factures</h1>
@if($canCreateInvoice)
    <p><a href="{{ route('billing.invoices.create') }}">+ Nouvelle facture</a></p>
@endif

<form method="get" action="{{ route('billing.invoices.index') }}" style="display:flex;flex-wrap:wrap;gap:.6rem;margin-bottom:1rem">
    <input type="search" name="q" value="{{ $search }}" placeholder="Numéro ou client" aria-label="Numéro ou client">
    <select name="status" aria-label="État">
        <option value="">Tous les états</option>
        @foreach($statuses as $code => $label)
            <option value="{{ $code }}" @selected($status === $code)>{{ $label }}</option>
        @endforeach
    </select>
    <button type="submit">Rechercher</button>
</form>

@if($invoices->isEmpty())
    <p><strong>Aucune facture trouvée.</strong></p>
@else
    <div style="overflow-x:auto">
        <table style="width:100%;text-align:left">
            <thead><tr><th>Numéro</th><th>Client</th><th>État</th><th>Total</th><th></th></tr></thead>
            <tbody>
            @foreach($invoices as $invoice)
                <tr>
                    <td>{{ $invoice->number ?? 'Sans numéro' }}</td>
                    <td>{{ $invoice->customer_name ?? '—' }}</td>
                    <td>{{ $statuses[$invoice->status] ?? $invoice->status }}</td>
                    <td>{{ number_format((int) $invoice->total_amount, 0, ',', ' ') }} {{ $invoice->currency }}</td>
                    <td><a href="{{ route('billing.invoices.show', $invoice->id) }}">Voir</a></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    {{ $invoices->links() }}
@endif
@endsection
