@extends('afree::layouts.app')
@section('page_title', 'Tableau de bord | Afree-ERP')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Pilotage</div><h1>Tableau de bord</h1>
    <p>Commandes de la période, factures et alertes de stock.</p></div>
</div>
<section class="paper">
    <form class="toolbar" method="get">
        <label>Début <input type="date" name="date_from" value="{{ $filter->dateFrom }}" required></label>
        <label>Fin <input type="date" name="date_to" value="{{ $filter->dateTo }}" required></label>
        <label>Fuseau <input name="timezone" value="{{ $filter->timezone }}" required></label>
        <label>Devise <select name="currency">
            @foreach(['XAF', 'XOF', 'EUR', 'USD'] as $currency)
                <option @selected($filter->currency === $currency)>{{ $currency }}</option>
            @endforeach
        </select></label>
        <button class="btn" type="submit">Filtrer</button>
    </form>
    @if($problem)<p role="alert">{{ $problem }}</p>@endif
</section>
@if($data)
<div class="grid" style="margin-top:1.25rem">
    @foreach([
        'invoiced_total' => ['Facturé', 'invoices'],
        'paid_total' => ['Encaissé et affecté aux factures', 'invoices'],
        'remaining_total' => ['Reste à payer', 'invoices'],
        'orders_count' => ['Commandes validées', 'sales'],
        'stock_low_count' => ['Alertes de stock bas actives', 'stock'],
    ] as $key => [$label, $source])
        <section class="tile">
            <h2>{{ $label }}</h2>
            <p><strong>{{ $data['formatted'][$key] ?? $data['values'][$key] ?? __('reporting::reporting.states.unavailable') }}</strong></p>
            <p class="muted">{{ __('reporting::reporting.states.'.$data['sources'][$source]['state']) }}</p>
            @if($data['sources'][$source]['updated_at'])
                <small>Dernière mise à jour : {{ $data['sources'][$source]['updated_at'] }}</small>
            @endif
        </section>
    @endforeach
</div>
<p class="muted">Les paiements et avoirs sont rapprochés des factures de la période. Les alertes de stock montrent l’état actuel.</p>
@if($canReadReports)
    <a class="btn" href="{{ route('reporting.reports.show', ['code' => 'invoices_payments'] + $filter->toArray()) }}">Ouvrir le rapport de facturation</a>
@endif
@endif
@endsection
