@extends('afree::layouts.app')
@section('page_title', __('crm::crm.opportunities.index_title').' | Afree-ERP')
@section('content')
@include('crm::opportunities.styles')
<header class="crm-head"><div><div class="eyebrow">{{ __('crm::crm.common.eyebrow') }}</div><h1>{{ __('crm::crm.opportunities.index_title') }}</h1></div>
    <div class="crm-row"><a class="btn secondary" href="{{ route('crm.leads.index') }}">{{ __('crm::crm.leads.index_title') }}</a>
    @if($canCreate)<a class="btn" href="{{ route('crm.opportunities.create', ['prospect' => request('prospect')]) }}">{{ __('crm::crm.opportunities.create_action') }}</a>@endif</div>
</header>
<nav class="crm-row">
    @foreach(['' => 'all', 'open' => 'open', 'won' => 'won', 'lost' => 'lost'] as $value => $key)
        <a href="{{ route('crm.opportunities.index', array_filter(['etat' => $value, 'prospect' => request('prospect')])) }}">{{ __('crm::crm.opportunities.results.'.$key) }}</a>
    @endforeach
</nav>
<div class="crm-table">
@if($opportunities->isEmpty())
    <p style="padding:1rem">{{ __('crm::crm.opportunities.empty') }}</p>
@else
    <table><thead><tr><th>{{ __('crm::crm.opportunities.title') }}</th><th>{{ __('crm::crm.opportunities.lead') }}</th><th>{{ __('crm::crm.opportunities.stage') }}</th><th>{{ __('crm::crm.opportunities.next_action') }}</th><th>{{ __('crm::crm.leads.owner') }}</th><th>{{ __('crm::crm.opportunities.result') }}</th></tr></thead>
    <tbody>@foreach($opportunities as $item)<tr>
        <td><a href="{{ route('crm.opportunities.show', $item->id) }}"><strong>{{ $item->title }}</strong></a></td>
        <td>{{ $item->lead_name }}</td>
        <td>{{ __('crm::crm.opportunities.stages.'.$item->stage) }}</td>
        <td>{{ $item->next_action ?: '—' }}@if($item->next_action_on) ({{ \Illuminate\Support\Carbon::parse($item->next_action_on)->format('d/m/Y') }})@endif</td>
        <td>{{ $item->owner_name ?: __('crm::crm.common.unassigned') }}</td>
        <td>{{ __('crm::crm.opportunities.results.'.($item->result ?? 'open')) }}</td>
    </tr>@endforeach</tbody></table>
@endif
</div>
@if($opportunities->hasPages()){{ $opportunities->links() }}@endif
@endsection
