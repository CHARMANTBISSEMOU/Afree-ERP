@extends('afree::layouts.app')

@section('page_title', 'Détail du paiement — Facturation')

@section('content')
@include('billing::payments.styles')

@php
    use Afree\Billing\Domain\Money;
    use Afree\Billing\Domain\Payment\InvoiceStatus;
    $ratio = $summary->amount > 0 ? (int) round(($summary->allocatedAmount / $summary->amount) * 100) : 0;
@endphp

<div class="bl-workspace">
    <section class="bl-hero">
        <div>
            <div class="bl-kicker">Facturation · Justificatif d’encaissement</div>
            <h1>Paiement de {{ Money::format($summary->amount, $summary->currency) }}</h1>
            <p>Client : <strong>{{ $summary->customerName }}</strong> · Reçu le {{ \Illuminate\Support\Carbon::parse($summary->paymentDate)->format('d/m/Y') }}</p>
        </div>
        <div class="bl-hero-actions">
            <a class="bl-btn bl-btn--secondary" href="{{ route('billing.payments.index') }}">← Tous les paiements</a>
            @if($canCreate)
                <a class="bl-btn bl-btn--teal" href="{{ route('billing.payments.create', ['customer_id' => $summary->customerId]) }}">+ Nouveau paiement</a>
            @endif
        </div>
    </section>

    <nav class="bl-tabs" aria-label="Navigation Facturation">
        @if($canReadInvoices ?? false)
            <a href="{{ route('billing.invoices.index') }}">Factures</a>
        @endif
        <a href="{{ route('billing.payments.index') }}" aria-current="page">Paiements</a>
        @if($canCreate)
            <a href="{{ route('billing.payments.create') }}">Enregistrer un paiement</a>
        @endif
        <a href="{{ route('billing.receivables.index') }}">Impayés &amp; échéances</a>
    </nav>

    @if(session('status'))
        <div class="bl-banner bl-banner--success" role="status">
            <div><strong>Opération réussie</strong>{{ session('status') }}</div>
        </div>
    @endif
    @if(session('notice'))
        <div class="bl-banner" role="status">
            <div><strong>Rejeu idempotent détecté</strong>{{ session('notice') }}</div>
        </div>
    @endif
    @if($errors->any())
        <div class="bl-banner bl-banner--error" role="alert">
            <div>
                <strong>Imputation impossible</strong>
                @foreach($errors->all() as $error)
                    <div>{{ $error }}</div>
                @endforeach
            </div>
        </div>
    @endif

    <section class="bl-kpis">
        <article class="bl-kpi bl-kpi--teal">
            <span class="bl-kpi-label">Montant encaissé</span>
            <strong class="bl-kpi-value">{{ Money::format($summary->amount, $summary->currency) }}</strong>
            <span class="bl-kpi-note">{{ $summary->methodLabel }}</span>
        </article>
        <article class="bl-kpi">
            <span class="bl-kpi-label">Déjà imputé</span>
            <strong class="bl-kpi-value">{{ Money::format($summary->allocatedAmount, $summary->currency) }}</strong>
            <span class="bl-kpi-note">{{ $ratio }} % affecté</span>
        </article>
        <article class="bl-kpi bl-kpi--amber">
            <span class="bl-kpi-label">Reste à affecter</span>
            <strong class="bl-kpi-value">{{ Money::format($summary->unallocatedAmount, $summary->currency) }}</strong>
            <span class="bl-kpi-note">{{ $summary->unallocatedAmount > 0 ? 'Disponible pour d’autres factures' : 'Paiement entièrement imputé' }}</span>
        </article>
    </section>

    <section class="bl-panel">
        <div class="bl-panel-head">
            <h2>Informations générales</h2>
            @if($summary->unallocatedAmount > 0)
                <span class="bl-pill bl-pill--credit">Reste à affecter : {{ Money::format($summary->unallocatedAmount, $summary->currency) }}</span>
            @else
                <span class="bl-pill bl-pill--paid">Entièrement affecté</span>
            @endif
        </div>

        <div class="bl-meta-grid">
            <div class="bl-meta-box">
                <span>Client</span>
                <strong>{{ $summary->customerName }}</strong>
                @if($summary->customerReference)
                    <small class="muted">{{ $summary->customerReference }}</small>
                @endif
            </div>
            <div class="bl-meta-box">
                <span>Date de règlement</span>
                <strong>{{ \Illuminate\Support\Carbon::parse($summary->paymentDate)->format('d/m/Y') }}</strong>
            </div>
            <div class="bl-meta-box">
                <span>Méthode</span>
                <strong>{{ $summary->methodLabel }}</strong>
            </div>
            <div class="bl-meta-box">
                <span>Référence justificatif</span>
                <strong>{{ $summary->reference ?: 'Non renseignée' }}</strong>
            </div>
            <div class="bl-meta-box">
                <span>Clé d’idempotence</span>
                <strong style="font-size:.84rem;font-family:monospace">{{ $summary->idempotencyKey }}</strong>
            </div>
            @if($payment->notes)
                <div class="bl-meta-box" style="grid-column:1/-1">
                    <span>Notes</span>
                    <strong>{{ $payment->notes }}</strong>
                </div>
            @endif
        </div>
    </section>

    <section class="bl-panel">
        <div class="bl-panel-head">
            <h2>Factures imputées ({{ count($summary->allocations) }})</h2>
        </div>

        @if($summary->allocations !== [])
            <div class="bl-table-wrap">
                <table class="bl-table">
                    <thead>
                        <tr>
                            <th>Facture</th>
                            <th>État facture</th>
                            <th class="bl-num">Total facture</th>
                            <th class="bl-num">Montant imputé par ce paiement</th>
                            <th class="bl-num">Solde restant facture</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($payment->allocations as $alloc)
                            @php
                                $inv = $alloc->invoice;
                                $invStatus = $inv !== null ? InvoiceStatus::tryFrom((string) $inv->status) : null;
                                $pillClass = match ($inv?->status) {
                                    'paid' => 'bl-pill--paid',
                                    'partially_paid' => 'bl-pill--partial',
                                    default => 'bl-pill--issued',
                                };
                            @endphp
                            <tr>
                                <td><span class="bl-strong">{{ $inv?->number ?? $alloc->invoice_id }}</span></td>
                                <td>
                                    <span class="bl-pill {{ $pillClass }}">
                                        {{ $invStatus?->label() ?? ($inv?->status ?? '—') }}
                                    </span>
                                </td>
                                <td class="bl-num">{{ $inv ? Money::format((int) $inv->total_amount, (string) $inv->currency) : '—' }}</td>
                                <td class="bl-num"><strong class="bl-strong">{{ Money::format((int) $alloc->amount, $summary->currency) }}</strong></td>
                                <td class="bl-num">{{ $inv ? Money::format($inv->computedBalanceAmount(), (string) $inv->currency) : '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <div class="bl-empty">
                <strong>Aucune facture imputée pour l’instant</strong>
                <p>Ce règlement constitue un crédit disponible pour le client {{ $summary->customerName }}.</p>
            </div>
        @endif
    </section>

    @if($summary->unallocatedAmount > 0 && $canCreate)
        <section class="bl-panel">
            <div class="bl-panel-head">
                <h2>Affecter le reste disponible ({{ Money::format($summary->unallocatedAmount, $summary->currency) }})</h2>
            </div>

            @if(count($eligibleInvoices) > 0)
                <form method="post" action="{{ route('billing.payments.allocate', $summary->id) }}">
                    @csrf
                    <div class="bl-table-wrap">
                        <table class="bl-table">
                            <thead>
                                <tr>
                                    <th>Facture</th>
                                    <th>Échéance</th>
                                    <th class="bl-num">Solde restant dû</th>
                                    <th class="bl-num">Montant à affecter</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($eligibleInvoices as $idx => $inv)
                                    @php
                                        $bal = $inv->computedBalanceAmount();
                                        $suggested = min($summary->unallocatedAmount, $bal);
                                    @endphp
                                    <tr>
                                        <td>
                                            <span class="bl-strong">{{ $inv->number ?? $inv->id }}</span>
                                            <input type="hidden" name="allocations[{{ $idx }}][invoice_id]" value="{{ $inv->id }}">
                                        </td>
                                        <td>{{ $inv->due_date ? $inv->due_date->format('d/m/Y') : 'Sans échéance' }}</td>
                                        <td class="bl-num">{{ Money::format($bal, (string) $inv->currency) }}</td>
                                        <td class="bl-num">
                                            <input type="text"
                                                   inputmode="decimal"
                                                   name="allocations[{{ $idx }}][amount]"
                                                   value="{{ old("allocations.$idx.amount", count($eligibleInvoices) === 1 ? Money::toDecimalString($suggested, $summary->currency) : '') }}"
                                                   placeholder="0"
                                                   class="bl-alloc-input">
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div style="margin-top:1rem;display:flex;justify-content:flex-end">
                        <button type="submit" class="bl-btn bl-btn--teal">Imputer le montant sélectionné</button>
                    </div>
                </form>
            @else
                <div class="bl-empty">
                    <strong>Aucune autre facture ouverte pour ce client en {{ $summary->currency }}</strong>
                    <p>Dès qu’une nouvelle facture sera émise pour {{ $summary->customerName }}, vous pourrez affecter ce reliquat.</p>
                </div>
            @endif
        </section>
    @endif
</div>
@endsection
