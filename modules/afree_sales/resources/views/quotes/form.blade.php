@extends('afree::layouts.app')
@section('page_title', __('sales::quotes.title').' | Afree-ERP')
@section('content')
@include('sales::quotes.styles')
<header class="sq-head"><div><div class="eyebrow">{{ __('sales::quotes.eyebrow') }}</div>
    <h1>{{ $quote ? $quote->number : __('sales::quotes.new') }}</h1></div></header>
@if($errors->any())<div class="sq-err" role="alert">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
<form method="post" action="{{ $quote ? route('sales.quotes.update', $quote->id) : route('sales.quotes.store') }}">
    @csrf
    @if($quote)@method('PUT')@endif
    <div class="sq-grid">
        @if(! $quote)
        <label>{{ __('sales::quotes.fields.customer_id') }}<input name="customer_id" value="{{ old('customer_id') }}" required maxlength="36" pattern="[0-9a-fA-F-]{36}"><small>{{ __('sales::quotes.fields.customer_hint') }}</small></label>
        @else
        <div><strong>{{ __('sales::quotes.fields.customer') }}</strong><br>{{ $quote->customer->name }} ({{ $quote->customer->reference }})</div>
        @endif
        <label>{{ __('sales::quotes.fields.issued_on') }}<input type="date" name="issued_on" required value="{{ old('issued_on', $quote?->issuedOn()->format('Y-m-d') ?? now()->format('Y-m-d')) }}"></label>
        <label>{{ __('sales::quotes.fields.valid_until') }}<input type="date" name="valid_until" required value="{{ old('valid_until', $quote?->validUntil()->format('Y-m-d') ?? now()->addDays(30)->format('Y-m-d')) }}"></label>
    </div>
    <h2>{{ __('sales::quotes.lines_title') }}</h2>
    <p>{{ __('sales::quotes.lines_hint') }}</p>
    <div class="sq-table"><table><thead><tr><th>{{ __('sales::quotes.fields.sku') }}</th><th>{{ __('sales::quotes.fields.quantity') }}</th><th>{{ __('sales::quotes.fields.discount') }}</th></tr></thead><tbody>
    @foreach($rows as $i => $row)<tr>
        <td><input name="lines[{{ $i }}][sku]" value="{{ $row['sku'] ?? '' }}" maxlength="64"></td>
        <td><input name="lines[{{ $i }}][quantity]" value="{{ $row['quantity'] ?? '' }}" inputmode="decimal" maxlength="12" placeholder="1"></td>
        <td><input name="lines[{{ $i }}][discount_percent]" value="{{ $row['discount_percent'] ?? '' }}" inputmode="decimal" maxlength="6" placeholder="0"></td>
    </tr>@endforeach</tbody></table></div>
    <label style="display:grid;gap:.2rem;margin-top:1rem">{{ __('sales::quotes.fields.notes') }}<textarea name="notes" rows="3" maxlength="2000">{{ old('notes', $quote?->notes()) }}</textarea></label>
    <div class="sq-actions"><button type="submit" class="btn">{{ __('sales::quotes.actions.save') }}</button>
        <a href="{{ $quote ? route('sales.quotes.show', $quote->id) : route('sales.quotes.index') }}">{{ __('sales::quotes.actions.cancel') }}</a></div>
</form>
@endsection
