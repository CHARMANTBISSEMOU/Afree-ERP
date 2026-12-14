@extends('afree::layouts.app')
@section('page_title', 'Détail de la facture | Afree-ERP')
@section('content')
<p><a href="{{ route('billing.invoices.index') }}">← Retour aux factures</a></p>
<h1>Facture {{ $invoice->number ?? 'sans numéro' }}</h1>
@if(session('billing_draft_saved'))
    <p role="status">Le brouillon a été enregistré.</p>
@endif
<p>Client : {{ $invoice->customer_name ?? '—' }}</p>
<p>État : {{ $statuses[$invoice->status] ?? $invoice->status }}</p>
<p>Date : {{ $invoice->issue_date ?? '—' }} · Échéance : {{ $invoice->due_date ?? '—' }}</p>

<div style="overflow-x:auto">
    <table style="width:100%;text-align:left">
        <thead><tr><th>Article</th><th>Quantité</th><th>Prix unitaire</th><th>Taxe</th><th>Total</th></tr></thead>
        <tbody>
        @forelse($lines as $line)
            <tr>
                <td>{{ $line->label }}</td>
                <td>{{ (float) $line->quantity }}</td>
                <td>{{ number_format((int) $line->unit_price, 0, ',', ' ') }}</td>
                <td>{{ (float) $line->tax_rate }} %</td>
                <td>{{ number_format((int) $line->total_amount, 0, ',', ' ') }}</td>
            </tr>
        @empty
            <tr><td colspan="5">Aucune ligne.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>

<p><strong>Total : {{ number_format((int) $invoice->total_amount, 0, ',', ' ') }} {{ $invoice->currency }}</strong></p>
@endsection