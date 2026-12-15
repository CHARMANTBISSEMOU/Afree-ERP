@extends('afree::layouts.app')

@section('page_title', 'Impayés et échéances — Facturation')

@section('content')
@include('billing::payments.styles')

@php
    use Afree\Billing\Domain\Money;
@endphp

<div class="bl-workspace">
    <section class="bl-hero bl-hero-receivables">
        <div>
            <div class="bl-kicker">Facturation · Suivi du recouvrement</div>
            <h1>Impayés &amp; échéances</h1>
            <p>Surveillez les soldes ouverts par client, identifiez les factures échues et encaissez directement le reste dû.</p>
        </div>
        <div class="bl-hero-actions">
            <a class="bl-btn bl-btn--secondary" href="{{ route('billing.receivables.export', request()->query()) }}">Exporter CSV</a>
            @if($canCreate)
                <form method="post" action="{{ route('billing.receivables.detect') }}" style="margin:0">
                    @csrf
                    <button type="submit" class="bl-btn bl-btn--secondary">Vérifier les retards</button>
                </form>
                <a class="bl-btn bl-btn--teal" href="{{ route('billing.payments.create') }}">+ Enregistrer un paiement</a>
            @endif
        </div>
    </section>

    <nav class="bl-tabs" aria-label="Navigation Facturation">
        @if($canReadInvoices ?? false)
            <a href="{{ route('billing.invoices.index') }}">Factures</a>
        @endif
        <a href="{{ route('billing.payments.index') }}">Paiements</a>
        @if($canCreate)
            <a href="{{ route('billing.payments.create') }}">Enregistrer un paiement</a>
        @endif
        <a href="{{ route('billing.receivables.index') }}" aria-current="page">Impayés &amp; échéances</a>
    </nav>

    @if(session('status'))
        <div class="bl-banner bl-banner--success" role="status">
            <div><strong>Contrôle des échéances</strong>{{ session('status') }}</div>
        </div>
    @endif

    <section class="bl-kpis">
        <article class="bl-kpi">
            <span class="bl-kpi-label">Créances ouvertes</span>
            <strong class="bl-kpi-value">{{ Money::format($kpis['totalOpen'], $defaultCurrency) }}</strong>
            <span class="bl-kpi-note">{{ $kpis['openCount'] }} facture(s) à solder</span>
        </article>
        <article class="bl-kpi bl-kpi--rose">
            <span class="bl-kpi-label">Montant en retard</span>
            <strong class="bl-kpi-value">{{ Money::format($kpis['totalOverdue'], $defaultCurrency) }}</strong>
            <span class="bl-kpi-note">{{ $kpis['overdueCount'] }} facture(s) échue(s)</span>
        </article>
        <article class="bl-kpi bl-kpi--teal">
            <span class="bl-kpi-label">À échoir</span>
            <strong class="bl-kpi-value">{{ $kpis['upcomingCount'] }}</strong>
            <span class="bl-kpi-note">Facture(s) dans les délais</span>
        </article>
    </section>

    <section class="bl-panel">
        <form method="get" action="{{ route('billing.receivables.index') }}" class="bl-filters">
            <div>
                <label for="rec-q">Recherche</label>
                <input id="rec-q" type="search" name="q" value="{{ $filters['q'] }}" placeholder="N° facture ou client…">
            </div>
            <div>
                <label for="rec-customer">Client</label>
                <select id="rec-customer" name="customer_id">
                    <option value="">Tous les clients</option>
                    @foreach($customers as $cust)
                        <option value="{{ $cust->customer_id }}" @selected($filters['customer_id'] === $cust->customer_id)>{{ $cust->customer_name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="rec-state">Échéance</label>
                <select id="rec-state" name="state">
                    <option value="all" @selected($filters['state'] === 'all')>Tous les impayés</option>
                    <option value="overdue" @selected($filters['state'] === 'overdue')>En retard uniquement</option>
                    <option value="upcoming" @selected($filters['state'] === 'upcoming')>À échoir uniquement</option>
                </select>
            </div>
            <div>
                <label for="rec-due">Échéance avant le</label>
                <input id="rec-due" type="date" name="due_before" value="{{ $filters['due_before'] }}">
            </div>
            <button type="submit" class="bl-btn">Filtrer</button>
            <a href="{{ route('billing.receivables.index') }}" class="bl-btn bl-btn--secondary">Réinitialiser</a>
        </form>

        @if($receivables !== [])
            <div class="bl-table-wrap">
                <table class="bl-table">
                    <thead>
                        <tr>
                            <th>Facture</th>
                            <th>Client</th>
                            <th>Échéance &amp; retard</th>
                            <th class="bl-num">Total facturé</th>
                            <th class="bl-num">Déjà encaissé</th>
                            <th class="bl-num">Solde dû</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($receivables as $item)
                            @php
                                $pct = $item->totalAmount > 0 ? (int) round(($item->paidAmount / $item->totalAmount) * 100) : 0;
                            @endphp
                            <tr>
                                <td>
                                    <span class="bl-strong">{{ $item->invoiceNumber }}</span>
                                    <span class="bl-sub">{{ $item->status === 'partially_paid' ? 'Partiellement payée' : 'Émise' }}</span>
                                </td>
                                <td>
                                    <span class="bl-strong">{{ $item->customerName }}</span>
                                </td>
                                <td>
                                    @if($item->dueDate)
                                        <span>{{ \Illuminate\Support\Carbon::parse($item->dueDate)->format('d/m/Y') }}</span>
                                    @else
                                        <span class="bl-sub">Sans échéance</span>
                                    @endif
                                    @if($item->isOverdue)
                                        <span class="bl-pill bl-pill--overdue">Retard {{ $item->daysOverdue }} j</span>
                                    @else
                                        <span class="bl-pill bl-pill--issued">À échoir</span>
                                    @endif
                                </td>
                                <td class="bl-num">{{ Money::format($item->totalAmount, $item->currency) }}</td>
                                <td class="bl-num">
                                    {{ Money::format($item->paidAmount, $item->currency) }}
                                    <div class="bl-progress {{ $item->isOverdue ? 'bl-progress--warn' : '' }}">
                                        <span style="width: {{ $pct }}%"></span>
                                    </div>
                                </td>
                                <td class="bl-num">
                                    <strong class="bl-strong">{{ Money::format($item->balanceAmount, $item->currency) }}</strong>
                                </td>
                                <td>
                                    @if($canCreate)
                                        <a class="bl-btn bl-btn--teal bl-btn--sm"
                                           href="{{ route('billing.payments.create', ['customer_id' => $item->customerId, 'invoice_id' => $item->invoiceId]) }}">
                                            Encaisser
                                        </a>
                                    @else
                                        <span class="bl-sub">Lecture seule</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <div class="bl-empty" role="status">
                <strong>Aucun impayé correspondant</strong>
                <p>Toutes les factures filtrées sont soldées ou aucune facture ouverte ne correspond à votre sélection.</p>
            </div>
        @endif
    </section>
</div>
@endsection
