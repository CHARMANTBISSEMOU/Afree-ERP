@extends('afree::layouts.app')
@section('page_title', __('sales::quotes.title').' | Afree-ERP')
@section('content')
@include('sales::quotes.styles')
<header class="sq-head"><div><div class="eyebrow">{{ __('sales::quotes.eyebrow') }}</div><h1>{{ __('sales::quotes.title') }}</h1><p>{{ __('sales::quotes.intro') }}</p></div>
    @if($can['create'])<a class="btn" href="{{ route('sales.quotes.create') }}">{{ __('sales::quotes.new') }}</a>@endif
</header>
<form class="sq-filters" method="get" action="{{ route('sales.quotes.index') }}" role="search">
    <label>{{ __('sales::quotes.fields.search_customer') }}<input name="customer" value="{{ request('customer') }}" maxlength="120"></label>
    <label>{{ __('sales::quotes.fields.status') }}<select name="status"><option value="">{{ __('sales::quotes.all_statuses') }}</option>
        @foreach(['draft','sent','accepted','refused','expired'] as $s)<option value="{{ $s }}" @selected(request('status') === $s)>{{ __('sales::quotes.statuses.'.$s) }}</option>@endforeach</select></label>
    <label>{{ __('sales::quotes.fields.from') }}<input type="date" name="from" value="{{ request('from') }}"></label>
    <label>{{ __('sales::quotes.fields.to') }}<input type="date" name="to" value="{{ request('to') }}"></label>
    <button type="submit" class="secondary">{{ __('sales::quotes.filter') }}</button>
    <a href="{{ route('sales.quotes.index') }}">{{ __('sales::quotes.reset') }}</a>
</form>
<div class="sq-table">
@if($quotes->isEmpty())
    <div style="padding:1.2rem"><strong>{{ __('sales::quotes.empty_title') }}</strong><p>{{ __('sales::quotes.empty_body') }}</p></div>
@else
    <table><thead><tr><th>{{ __('sales::quotes.fields.number') }}</th><th>{{ __('sales::quotes.fields.customer') }}</th><th>{{ __('sales::quotes.fields.issued_on') }}</th><th>{{ __('sales::quotes.fields.valid_until') }}</th><th>{{ __('sales::quotes.fields.status') }}</th><th class="num">{{ __('sales::quotes.fields.total_incl') }}</th><th><span class="sr-only">{{ __('sales::quotes.open') }}</span></th></tr></thead>
    <tbody>@foreach($quotes as $q)<tr>
        <td><a href="{{ route('sales.quotes.show', $q->id) }}"><strong>{{ $q->number }}</strong></a></td>
        <td>{{ $q->customer_name }}</td>
        <td>{{ \Illuminate\Support\Carbon::parse($q->issued_on)->format('d/m/Y') }}</td>
        <td>{{ \Illuminate\Support\Carbon::parse($q->valid_until)->format('d/m/Y') }}</td>
        <td><span class="sq-status {{ $q->status }}">{{ __('sales::quotes.statuses.'.$q->status) }}</span></td>
        <td class="num">{{ number_format((float) $q->total, $q->currency === 'XAF' || $q->currency === 'XOF' ? 0 : 2, ',', ' ') }} {{ $q->currency }}</td>
        <td><a href="{{ route('sales.quotes.show', $q->id) }}">{{ __('sales::quotes.open') }}</a></td>
    </tr>@endforeach</tbody></table>
@endif
</div>
@if($quotes->hasPages())<div style="margin-top:1rem">{{ $quotes->links() }}</div>@endif
@endsection
