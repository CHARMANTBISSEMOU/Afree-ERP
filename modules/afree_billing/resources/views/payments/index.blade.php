@extends('afree::layouts.app')

@section('page_title', 'Paiements clients — Facturation')

@section('content')
@include('billing::payments.styles')

@php
    use Afree\Billing\Domain\Money;

    $methodIcon = static fn (string $code): string => match ($code) {
        'cash' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/></svg>',
        'bank_transfer' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 10h18M5 10V19M9 10V19M15 10V19M19 10V19M2 19h20M12 3 2 8h20L12 3z"/></svg>',
        'check' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M7 11h6M7 15h4M15 14l2 2 3-3"/></svg>',
        'mobile_money' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="7" y="2" width="10" height="20" rx="2"/><path d="M11 18h2M10 9l2 2 2-2"/></svg>',
        default => '',
    };
@endphp

<div class="bl-workspace">
    <section class="bl-hero">
        <div>
            <div class="bl-kicker">Facturation · Encaissements</div>
            <h1>Paiements clients</h1>
            <p>Enregistrez manuellement les règlements reçus, imputez-les sur une ou plusieurs factures et suivez le reste à affecter.</p>
        </div>
        <div class="bl-hero-actions">
            <a class="bl-btn bl-btn--secondary" href="{{ route('billing.payments.export', request()->query()) }}">Exporter CSV</a>
            <a class="bl-btn bl-btn--secondary" href="{{ route('billing.receivables.index') }}">Voir les impayés</a>
            @if($canCreate)
                <a class="bl-btn bl-btn--teal" href="{{ route('billing.payments.create') }}">+ Enregistrer un paiement</a>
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
            <div><strong>Confirmation</strong>{{ session('status') }}</div>
        </div>
    @endif

    <section class="bl-kpis" aria-label="Indicateurs des paiements">
        <article class="bl-kpi bl-kpi--teal">
            <span class="bl-kpi-label">Total encaissé</span>
            <strong class="bl-kpi-value">{{ Money::format($kpis['collected'], $defaultCurrency) }}</strong>
            <span class="bl-kpi-note">{{ $kpis['count'] }} règlement(s) enregistré(s)</span>
        </article>
        <article class="bl-kpi">
            <span class="bl-kpi-label">Montant imputé</span>
            <strong class="bl-kpi-value">{{ Money::format($kpis['allocated'], $defaultCurrency) }}</strong>
            <span class="bl-kpi-note">Affecté aux factures émises</span>
        </article>
        <article class="bl-kpi bl-kpi--amber">
            <span class="bl-kpi-label">Reste à affecter</span>
            <strong class="bl-kpi-value">{{ Money::format($kpis['unallocated'], $defaultCurrency) }}</strong>
            <span class="bl-kpi-note">Avances et reliquats disponibles</span>
        </article>
        <article class="bl-kpi bl-kpi--rose">
            <span class="bl-kpi-label">Impayés / retards</span>
            <strong class="bl-kpi-value">{{ Money::format($kpis['outstanding'], $defaultCurrency) }}</strong>
            <span class="bl-kpi-note">{{ $kpis['overdueCount'] }} facture(s) échue(s) ({{ Money::format($kpis['overdueTotal'], $defaultCurrency) }})</span>
        </article>
    </section>

    <section class="bl-panel">
        <form method="get" action="{{ route('billing.payments.index') }}" class="bl-filters">
            <div>
                <label for="filter-q">Recherche</label>
                <input id="filter-q" type="search" name="q" value="{{ $filters['q'] }}" placeholder="Client, référence paiement, n° facture…">
            </div>
            <div>
                <label for="filter-customer">Client</label>
                <select id="filter-customer" name="customer_id">
                    <option value="">Tous les clients</option>
                    @foreach($customers as $cust)
                        <option value="{{ $cust->customer_id }}" @selected($filters['customer_id'] === $cust->customer_id)>{{ $cust->customer_name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="filter-method">Méthode</label>
                <select id="filter-method" name="method">
                    <option value="">Toutes</option>
                    @foreach($methods as $method)
                        <option value="{{ $method->value }}" @selected($filters['method'] === $method->value)>{{ $method->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="filter-state">Imputation</label>
                <select id="filter-state" name="allocation_state">
                    <option value="all" @selected($filters['allocation_state'] === 'all')>Tous les états</option>
                    <option value="allocated" @selected($filters['allocation_state'] === 'allocated')>Entièrement affectés</option>
                    <option value="partial" @selected($filters['allocation_state'] === 'partial')>Partiellement affectés</option>
                    <option value="unallocated" @selected($filters['allocation_state'] === 'unallocated')>Non affectés</option>
                </select>
            </div>
            <button type="submit" class="bl-btn">Filtrer</button>
            <a href="{{ route('billing.payments.index') }}" class="bl-btn bl-btn--secondary">Réinitialiser</a>
        </form>

        @if($payments->count() > 0)
            <div class="bl-table-wrap">
                <table class="bl-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Client</th>
                            <th>Méthode &amp; réf.</th>
                            <th class="bl-num">Montant</th>
                            <th class="bl-num">Reste à affecter</th>
                            <th>Factures concernées</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($payments as $row)
                            @php
                                $summary = $paymentQuery->toSummary($row);
                                $ratio = $summary->amount > 0 ? (int) round(($summary->allocatedAmount / $summary->amount) * 100) : 0;
                            @endphp
                            <tr>
                                <td>
                                    <span class="bl-strong">{{ \Illuminate\Support\Carbon::parse($summary->paymentDate)->format('d/m/Y') }}</span>
                                    <span class="bl-sub">{{ $summary->currency }}</span>
                                </td>
                                <td>
                                    <span class="bl-strong">{{ $summary->customerName }}</span>
                                    @if($summary->customerReference)
                                        <span class="bl-sub">{{ $summary->customerReference }}</span>
                                    @endif
                                </td>
                                <td>
                                    <span class="bl-method">{!! $methodIcon($summary->methodCode) !!}{{ $summary->methodLabel }}</span>
                                    @if($summary->reference)
                                        <span class="bl-sub">Réf. : {{ $summary->reference }}</span>
                                    @endif
                                </td>
                                <td class="bl-num">
                                    <span class="bl-strong">{{ Money::format($summary->amount, $summary->currency) }}</span>
                                    <div class="bl-progress" title="{{ $ratio }}% imputé">
                                        <span style="width: {{ $ratio }}%"></span>
                                    </div>
                                </td>
                                <td class="bl-num">
                                    @if($summary->unallocatedAmount > 0)
                                        <span class="bl-pill bl-pill--credit">{{ Money::format($summary->unallocatedAmount, $summary->currency) }}</span>
                                    @else
                                        <span class="bl-pill bl-pill--paid">Soldé (0)</span>
                                    @endif
                                </td>
                                <td>
                                    @if($summary->allocations !== [])
                                        <div class="bl-chips">
                                            @foreach($summary->allocations as $alloc)
                                                <span class="bl-chip">
                                                    {{ $alloc->invoiceNumber }} · {{ Money::format($alloc->amount, $summary->currency) }}
                                                </span>
                                            @endforeach
                                        </div>
                                    @else
                                        <span class="bl-sub">Aucune facture affectée</span>
                                    @endif
                                </td>
                                <td>
                                    <a class="bl-btn bl-btn--secondary bl-btn--sm" href="{{ route('billing.payments.show', $summary->id) }}">
                                        {{ $summary->unallocatedAmount > 0 && $canCreate ? 'Détail / Imputer' : 'Détail' }}
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if($payments->hasPages())
                <nav class="bl-pagination" aria-label="Pagination des paiements">
                    <div>
                        @if($payments->previousPageUrl())
                            <a class="bl-btn bl-btn--secondary bl-btn--sm" href="{{ $payments->previousPageUrl() }}">← Précédente</a>
                        @endif
                    </div>
                    <span>Page {{ $payments->currentPage() }} sur {{ $payments->lastPage() }}</span>
                    <div>
                        @if($payments->nextPageUrl())
                            <a class="bl-btn bl-btn--secondary bl-btn--sm" href="{{ $payments->nextPageUrl() }}">Suivante →</a>
                        @endif
                    </div>
                </nav>
            @endif
        @else
            <div class="bl-empty" role="status">
                <strong>Aucun paiement enregistré pour ces critères</strong>
                <p>Enregistrez un règlement manuel (espèces, virement, chèque ou Mobile Money) et affectez-le aux factures du client.</p>
                @if($canCreate)
                    <a class="bl-btn bl-btn--teal" href="{{ route('billing.payments.create') }}">Enregistrer un paiement</a>
                @endif
            </div>
        @endif
    </section>
</div>
@endsection
