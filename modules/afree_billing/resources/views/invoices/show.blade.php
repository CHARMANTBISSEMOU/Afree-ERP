@extends('afree::layouts.app')
@section('page_title', 'Détail de la facture | Afree-ERP')
@section('content')
<p><a href="{{ route('billing.invoices.index') }}">← Retour aux factures</a></p>
<h1>Facture {{ $invoice->number ?? 'sans numéro' }}</h1>
@if(session('billing_draft_saved'))
    <p role="status">Le brouillon a été enregistré.</p>
@endif
<p>Client : {{ $invoice->customer_name ?? '—' }}</p>
@if($salesOrder !== null)
    <p>Commande d’origine : <a href="{{ route('sales.orders.show', ['orderId' => $salesOrder->id]) }}">{{ $salesOrder->number }}</a></p>
@endif
@if(session('status'))
    <p class="notice" role="status">{{ session('status') }}</p>
@endif
<section class="sample" aria-label="État et prochaine étape">
    <p><strong>État : {{ $statuses[$invoice->status] ?? $invoice->status }}</strong></p>
    @if($invoice->status === 'draft')
        <p>Ce brouillon n’a pas de numéro définitif. Vérifiez le client, les articles et les montants avant l’émission.</p>
        @if($canIssueInvoice)
            <form method="POST" action="{{ route('billing.invoices.issue', $invoice->id) }}">
                @csrf
                <button type="submit">Émettre la facture</button>
            </form>
        @else
            <p>Seule une personne autorisée peut émettre cette facture.</p>
        @endif
    @elseif($balanceLabel !== null)
        <p><strong>Reste à payer : {{ $balanceLabel }}</strong></p>
        @if($canRecordPayment)
            <p>Une fois le règlement reçu, enregistrez-le sur cette facture.</p>
            <a class="btn" href="{{ route('billing.payments.create', ['invoice_id' => $invoice->id]) }}">Enregistrer un paiement</a>
        @endif
    @elseif(in_array($invoice->status, ['paid', 'credited', 'settled'], true))
        <p>Aucun paiement supplémentaire n’est attendu.</p>
    @elseif($invoice->status === 'cancelled')
        <p>Cette facture est annulée. Aucun paiement ne peut être enregistré.</p>
    @endif
</section>
<p>Date : {{ $invoice->issue_date ?? '—' }} · Échéance : {{ $invoice->due_date ?? '—' }}</p>
@if($invoice->status !== 'draft' && $invoice->status !== 'cancelled')
    <p><a href="{{ route('billing.invoices.pdf', $invoice->id) }}">Télécharger le PDF</a></p>
@endif
@if($canCancelDraft)
    <form method="POST" action="{{ route('billing.invoices.cancel', $invoice->id) }}" style="display:inline">
        @csrf
        <label>Motif d’annulation <input name="reason" required minlength="3" maxlength="1000"></label>
        <button type="submit">Annuler le brouillon</button>
    </form>
@endif
@if($canIssueCredit)
    <form method="POST" action="{{ route('billing.invoices.credit-notes.store', $invoice->id) }}">
        @csrf
        <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid7() }}">
        <label>Montant de l’avoir ({{ $invoice->currency }}) <input name="amount" type="number" min="{{ \Afree\Billing\Domain\Money::precision($invoice->currency) === 0 ? '1' : '0.01' }}" step="{{ \Afree\Billing\Domain\Money::precision($invoice->currency) === 0 ? '1' : '0.'.str_repeat('0', \Afree\Billing\Domain\Money::precision($invoice->currency) - 1).'1' }}" required></label>
        <label>Motif <input name="reason" required minlength="3" maxlength="1000"></label>
        <button type="submit">Émettre un avoir</button>
    </form>
@endif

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
