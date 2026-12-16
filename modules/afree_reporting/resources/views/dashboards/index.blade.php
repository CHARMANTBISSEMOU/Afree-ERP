@extends('afree::layouts.app')
@section('page_title', 'Tableau de bord | Afree-ERP')
@push('afree_head')
    <link rel="stylesheet" href="{{ asset('css/afree-pilotage.css') }}?v=1">
@endpush
@section('content')
@php
    use Afree\Reporting\Presentation\DashboardChart;

    $today = new DateTimeImmutable('today', new DateTimeZone($filter->timezone));
    $dateTo = $today->format('Y-m-d');
    $ranges = [
        'Ce mois' => $today->modify('first day of this month'),
        '7 jours' => $today->modify('-6 days'),
        '30 jours' => $today->modify('-29 days'),
        '90 jours' => $today->modify('-89 days'),
    ];
    $isPreset = $filter->dateTo === $dateTo && in_array($filter->dateFrom, array_map(static fn (DateTimeImmutable $from): string => $from->format('Y-m-d'), $ranges), true);
    $dateLabel = static fn (string $value): string => (new DateTimeImmutable($value))->format('d/m/Y');
    $points = $series ?? [];
@endphp
<div class="pilot-dashboard">
    <header class="pilot-hero">
        <div>
            <p class="pilot-kicker">Pilotage · Organisation active</p>
            <h1>Tableau de bord</h1>
            <p>Suivez les ventes, les encaissements et les alertes de votre organisation.</p>
        </div>
        <div class="pilot-period">
            <span>Période affichée</span>
            <strong>{{ $dateLabel($filter->dateFrom) }} au {{ $dateLabel($filter->dateTo) }}</strong>
            <small>{{ $filter->currency }} · {{ $filter->timezone }}</small>
        </div>
    </header>

    <section class="pilot-card pilot-filters" aria-labelledby="pilot-filter-title">
        <h2 id="pilot-filter-title">Période et devise</h2>
        <nav class="pilot-presets" aria-label="Périodes rapides">
            @foreach($ranges as $label => $from)
                @php
                    $fromDate = $from->format('Y-m-d');
                @endphp
                <a class="btn secondary" href="{{ route('reporting.dashboard', array_replace($filter->toArray(), ['date_from' => $fromDate, 'date_to' => $dateTo])) }}"
                    @if($filter->dateFrom === $fromDate && $filter->dateTo === $dateTo) aria-current="true" @endif>{{ $label }}</a>
            @endforeach
        </nav>
        <details class="pilot-filter-advanced" @if($problem || !$isPreset) open @endif>
        <summary>Dates, devise et fuseau</summary>
        <form class="pilot-filter-grid" method="get" action="{{ route('reporting.dashboard') }}">
            <div>
                <label for="pilot-date-from">Début</label>
                <input id="pilot-date-from" type="date" name="date_from" value="{{ $filter->dateFrom }}" required>
            </div>
            <div>
                <label for="pilot-date-to">Fin</label>
                <input id="pilot-date-to" type="date" name="date_to" value="{{ $filter->dateTo }}" required>
            </div>
            <div>
                <label for="pilot-currency">Devise</label>
                <select id="pilot-currency" name="currency">
                    @foreach(['XAF' => 'XAF (FCFA)', 'XOF' => 'XOF (FCFA)', 'EUR' => 'EUR', 'USD' => 'USD'] as $code => $name)
                        <option value="{{ $code }}" @selected($filter->currency === $code)>{{ $name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="pilot-timezone">Fuseau</label>
                <input id="pilot-timezone" name="timezone" value="{{ $filter->timezone }}" list="pilot-zones" required>
                <datalist id="pilot-zones">
                    @foreach(['Africa/Douala','Africa/Abidjan','Africa/Kinshasa','Europe/Paris','UTC'] as $zone)
                        <option value="{{ $zone }}"></option>
                    @endforeach
                </datalist>
            </div>
            <button class="btn" type="submit">Appliquer</button>
        </form>
        </details>
        @if($problem)<p class="alert danger" role="alert">{{ $problem }}</p>@endif
    </section>

    @if($data)
    @php
        $paid = $data['values']['paid_total'] ?? null;
        $remaining = $data['values']['remaining_total'] ?? null;
        // The bar describes the amount paid out of paid plus outstanding; credits make this differ from gross invoicing.
        $reconciled = $paid !== null && $remaining !== null ? (float) $paid + $remaining : null;
        $ratio = $reconciled !== null && $reconciled > 0 ? (int) round(100 * max(0, $paid) / $reconciled) : null;
    @endphp
    <section aria-labelledby="pilot-kpi-title">
        <header class="pilot-section-head">
            <div><p class="pilot-kicker">En un coup d’œil</p><h2 id="pilot-kpi-title">Indicateurs clés</h2></div>
            @if($canReadReports)
                <a class="quiet-link" href="{{ route('reporting.reports.show', ['code' => 'invoices_payments'] + $filter->toArray()) }}">Rapport de facturation</a>
            @endif
        </header>
        <div class="pilot-kpis">
        @foreach([
            'invoiced_total' => ['Facturé TTC', 'invoices', 'Factures émises sur la période', 'bill'],
            'paid_total' => ['Encaissé', 'invoices', 'Règlements affectés à ces factures', 'paid'],
            'remaining_total' => ['Reste à payer', 'invoices', 'Solde actuel de ces factures', 'due'],
            'orders_count' => ['Commandes validées', 'sales', 'Sur la période et dans cette devise', 'orders'],
            'stock_low_count' => ['Alertes de stock bas', 'stock', 'Alertes actives maintenant', 'stock'],
        ] as $key => [$label, $source, $definition, $tone])
            @php
                $value = $data['values'][$key] ?? null;
            @endphp
            <div class="pilot-kpi pilot-kpi-{{ $tone }}" data-pilot-kpi="{{ $key }}">
                <span>{{ $label }}</span>
                <strong @class(['pilot-unavailable' => $value === null])>{{ $value === null ? 'Données indisponibles' : DashboardChart::value($value, $source === 'invoices' ? $filter->currency : null) }}</strong>
                <small>{{ $definition }}</small>
            </div>
        @endforeach
        </div>
    </section>

    <section aria-labelledby="pilot-charts-title">
        <header class="pilot-section-head"><div><p class="pilot-kicker">Tendances</p><h2 id="pilot-charts-title">Activité sur la période</h2></div></header>
        <div class="pilot-chart-layout">
            <article class="pilot-card">
                <h3>Factures émises et encaissements</h3>
                <p>Le facturé est classé par date d’émission ; les encaissements, par date de paiement. Montants en {{ $filter->currency }}.</p>
                @include('reporting::dashboards.chart', [
                    'points' => $points, 'legends' => ['invoiced' => 'Facturé TTC', 'received' => 'Paiements enregistrés'],
                    'chartCurrency' => $filter->currency, 'chartId' => 'finance', 'chartTitle' => 'Factures et encaissements par période',
                ])
            </article>
            <article class="pilot-card pilot-collection">
                <h3>Règlement des factures</h3>
                <p>Sur les factures émises durant la période sélectionnée.</p>
                @if($ratio !== null)
                    <strong class="pilot-share">{{ $ratio }}<small> %</small></strong>
                    <p>Part encaissée sur le total réglé + restant.</p>
                    <div class="pilot-meter" role="meter" aria-label="Part encaissée" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $ratio }}">
                        <span style="width:{{ $ratio }}%"></span>
                    </div>
                    <dl class="pilot-finance-split">
                        <div><dt><i class="pilot-dot pilot-received" aria-hidden="true"></i>Encaissé</dt><dd>{{ DashboardChart::value($paid, $filter->currency) }}</dd></div>
                        <div><dt><i class="pilot-dot pilot-balance" aria-hidden="true"></i>Reste à payer</dt><dd>{{ DashboardChart::value($remaining, $filter->currency) }}</dd></div>
                    </dl>
                @elseif($reconciled === null)
                    <div class="pilot-chart-empty"><strong>Données indisponibles</strong><span>La source Facturation ne permet pas encore de calculer la part encaissée.</span></div>
                @else
                    <div class="pilot-chart-empty"><strong>Aucun montant à rapprocher</strong><span>Aucun montant réglé ou restant à payer pour ces factures.</span></div>
                @endif
            </article>
            <article class="pilot-card">
                <h3>Commandes validées</h3>
                <p>Nombre de commandes validées, hors brouillons, dans la devise sélectionnée.</p>
                @include('reporting::dashboards.chart', [
                    'points' => $points, 'legends' => ['orders' => 'Commandes validées'],
                    'chartCurrency' => null, 'chartId' => 'orders', 'chartTitle' => 'Commandes validées par période',
                ])
                @if($canReadReports)
                    <a class="quiet-link pilot-action" href="{{ route('reporting.reports.show', ['code' => 'sales'] + $filter->toArray()) }}">Ouvrir le rapport de ventes</a>
                @endif
            </article>
            @includeIf('reporting::dashboards.actions', ['actions' => $actions ?? null])
        </div>
    </section>
    @endif
</div>
@endsection
