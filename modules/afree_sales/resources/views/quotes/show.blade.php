@extends('afree::layouts.app')
@section('page_title', $quote->number.' | Afree-ERP')
@section('content')
@include('sales::quotes.styles')
@php($c = $quote->currency)
@php($st = $quote->status()->value)
<header class="sq-head"><div><div class="eyebrow">{{ __('sales::quotes.eyebrow') }}</div><h1>{{ $quote->number }} <span class="sq-status {{ $st }}">{{ __('sales::quotes.statuses.'.$st) }}</span></h1>
    <p>{{ $quote->customer->name }} ({{ $quote->customer->reference }}) · {{ $quote->issuedOn()->format('d/m/Y') }} → {{ $quote->validUntil()->format('d/m/Y') }}</p></div>
    <a href="{{ route('sales.quotes.index') }}">{{ __('sales::quotes.actions.back') }}</a></header>
@if(session('status'))<div class="sq-flash" role="status">{{ session('status') }}</div>@endif
@if($errors->any())<div class="sq-err" role="alert">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
<div class="sq-actions">
    @if($st === 'draft' && $can['update'])<a class="btn secondary" href="{{ route('sales.quotes.edit', $quote->id) }}">{{ __('sales::quotes.actions.edit') }}</a>@endif
    @if($st === 'draft' && $can['send'])<form method="post" action="{{ route('sales.quotes.send', $quote->id) }}">@csrf<button class="btn">{{ __('sales::quotes.actions.send') }}</button></form>@endif
    @if($st === 'sent' && $can['accept'])<form method="post" action="{{ route('sales.quotes.accept', $quote->id) }}" onsubmit="return confirm(@js(__('sales::quotes.actions.confirm_accept')))">@csrf<button class="btn">{{ __('sales::quotes.actions.accept') }}</button></form>@endif
    @if($st === 'sent' && $can['reject'])<form method="post" action="{{ route('sales.quotes.reject', $quote->id) }}" onsubmit="return confirm(@js(__('sales::quotes.actions.confirm_reject')))">@csrf<button class="btn secondary">{{ __('sales::quotes.actions.reject') }}</button></form>@endif
    @if($st === 'accepted' && ($can['order'] ?? false) && \Illuminate\Support\Facades\Route::has('sales.orders.from-quote'))<form method="post" action="{{ route('sales.orders.from-quote', ['quoteId' => $quote->id]) }}">@csrf<button class="btn">{{ __('sales::quotes.actions.create_order') }}</button></form>@endif
    <a class="btn secondary" href="{{ route('sales.quotes.print', $quote->id) }}" target="_blank" rel="noopener">{{ __('sales::quotes.actions.print') }}</a>
</div>
<div class="sq-table"><table><thead><tr><th>{{ __('sales::quotes.fields.sku') }}</th><th>{{ __('sales::quotes.fields.label') }}</th><th class="num">{{ __('sales::quotes.fields.quantity') }}</th><th class="num">{{ __('sales::quotes.fields.unit_price') }}</th><th class="num">{{ __('sales::quotes.fields.discount') }}</th><th class="num">{{ __('sales::quotes.fields.tax') }}</th><th class="num">{{ __('sales::quotes.fields.total_excl') }}</th></tr></thead><tbody>
@foreach($quote->lines() as $l)<tr><td>{{ $l->sku }}</td><td>{{ $l->label }}</td><td class="num">{{ rtrim(rtrim($l->quantity, '0'), '.') }}</td>
    <td class="num">{{ \Afree\Sales\Domain\Quote\Money::toDecimal($l->unitPriceMinor, $c) }}</td><td class="num">{{ $l->discountPercent }}</td><td class="num">{{ $l->taxPercent }}</td>
    <td class="num">{{ \Afree\Sales\Domain\Quote\Money::toDecimal($l->totals->netMinor, $c) }}</td></tr>@endforeach</tbody></table></div>
<div class="sq-totals">
    <div><span>{{ __('sales::quotes.fields.total_excl') }}</span><strong>{{ \Afree\Sales\Domain\Quote\Money::toDecimal($quote->totals()->subtotalMinor, $c) }} {{ $c }}</strong></div>
    <div><span>{{ __('sales::quotes.fields.tax_total') }}</span><strong>{{ \Afree\Sales\Domain\Quote\Money::toDecimal($quote->totals()->taxMinor, $c) }} {{ $c }}</strong></div>
    <div><span>{{ __('sales::quotes.fields.total_incl') }}</span><strong>{{ \Afree\Sales\Domain\Quote\Money::toDecimal($quote->totals()->totalMinor, $c) }} {{ $c }}</strong></div>
</div>
@if($quote->notes())<p><strong>{{ __('sales::quotes.fields.notes') }}</strong><br>{{ $quote->notes() }}</p>@endif
@endsection
