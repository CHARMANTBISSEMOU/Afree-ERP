<!doctype html>
<html lang="{{ app()->getLocale() }}"><head><meta charset="utf-8"><title>{{ $quote->number }}</title>
<style>body{font-family:Arial,sans-serif;color:#111;margin:2rem auto;max-width:48rem;font-size:14px}h1{margin:0 0 .3rem}table{border-collapse:collapse;width:100%;margin-top:1rem}th,td{border-bottom:1px solid #ccc;padding:.4rem;text-align:left}.num{text-align:right}.tot{margin-left:auto;width:18rem;margin-top:1rem}.tot div{display:flex;justify-content:space-between;padding:.2rem 0}.meta{display:flex;justify-content:space-between;gap:1rem;margin-top:1rem}button{margin-bottom:1rem;padding:.5rem 1rem}@media print{button{display:none}body{margin:0}}</style></head><body>
@php($c = $quote->currency)
<button onclick="window.print()">{{ __('sales::quotes.print.print_now') }}</button>
<h1>{{ __('sales::quotes.print.title') }} {{ $quote->number }}</h1>
<div>{{ __('sales::quotes.fields.issued_on') }} : {{ $quote->issuedOn()->format('d/m/Y') }} · {{ __('sales::quotes.print.validity') }} {{ $quote->validUntil()->format('d/m/Y') }}</div>
<div class="meta"><div><strong>{{ __('sales::quotes.print.to') }}</strong><br>{{ $quote->customer->name }}<br>{{ $quote->customer->reference }}@if($quote->customer->taxId)<br>{{ $quote->customer->taxId }}@endif
@if($quote->customer->billingAddress)<br>{{ $quote->customer->billingAddress['line1'] ?? '' }} {{ $quote->customer->billingAddress['city'] ?? '' }}@endif</div>
@if($quote->customer->paymentTermDays !== null)<div>{{ __('sales::quotes.print.payment_term') }} : {{ $quote->customer->paymentTermDays }} {{ __('sales::quotes.print.days') }}</div>@endif</div>
<table><thead><tr><th>{{ __('sales::quotes.fields.sku') }}</th><th>{{ __('sales::quotes.fields.label') }}</th><th class="num">{{ __('sales::quotes.fields.quantity') }}</th><th class="num">{{ __('sales::quotes.fields.unit_price') }}</th><th class="num">{{ __('sales::quotes.fields.discount') }}</th><th class="num">{{ __('sales::quotes.fields.total_excl') }}</th></tr></thead><tbody>
@foreach($quote->lines() as $l)<tr><td>{{ $l->sku }}</td><td>{{ $l->label }}</td><td class="num">{{ rtrim(rtrim($l->quantity, '0'), '.') }}</td><td class="num">{{ \Afree\Sales\Domain\Quote\Money::toDecimal($l->unitPriceMinor, $c) }}</td><td class="num">{{ $l->discountPercent }}</td><td class="num">{{ \Afree\Sales\Domain\Quote\Money::toDecimal($l->totals->netMinor, $c) }}</td></tr>@endforeach</tbody></table>
<div class="tot"><div><span>{{ __('sales::quotes.fields.total_excl') }}</span><span>{{ \Afree\Sales\Domain\Quote\Money::toDecimal($quote->totals()->subtotalMinor, $c) }} {{ $c }}</span></div>
<div><span>{{ __('sales::quotes.fields.tax_total') }}</span><span>{{ \Afree\Sales\Domain\Quote\Money::toDecimal($quote->totals()->taxMinor, $c) }} {{ $c }}</span></div>
<div><strong>{{ __('sales::quotes.fields.total_incl') }}</strong><strong>{{ \Afree\Sales\Domain\Quote\Money::toDecimal($quote->totals()->totalMinor, $c) }} {{ $c }}</strong></div></div>
@if($quote->notes())<p>{{ $quote->notes() }}</p>@endif
</body></html>
