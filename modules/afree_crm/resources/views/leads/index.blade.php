@extends('afree::layouts.app')
@section('page_title', __('crm::crm.leads.index_title').' | Afree-ERP')
@section('content')
<style>
.sr-only{position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0}.crm-head{display:flex;align-items:flex-start;justify-content:space-between;gap:1rem;flex-wrap:wrap;margin-bottom:1.2rem}.crm-head h1{margin:.2rem 0}.crm-head p{margin:0}.crm-search{display:flex;gap:.55rem;max-width:34rem;margin:1rem 0}.crm-search input{flex:1;min-width:0}.crm-table{overflow-x:auto;border:1px solid var(--line);border-radius:.7rem;background:#fff}.crm-table table{border-collapse:collapse;width:100%;font-size:.94rem}.crm-table th,.crm-table td{padding:.68rem .75rem;text-align:left;white-space:nowrap;border-bottom:1px solid var(--line)}.crm-table th{background:#f1f6fa;font-size:.8rem;color:#405a72}.crm-table tbody tr:last-child td{border-bottom:0}.crm-empty{padding:1.2rem}.crm-empty p{margin-bottom:0}.crm-status{display:inline-block;padding:.2rem .52rem;border-radius:999px;background:#eaf1f7;font-size:.8rem;font-weight:700}.crm-pagination{margin-top:1rem}.crm-pagination nav{display:flex;justify-content:space-between;gap:.7rem;align-items:center;flex-wrap:wrap}
</style>
<header class="crm-head"><div><div class="eyebrow">{{ __('crm::crm.common.eyebrow') }}</div><h1>{{ __('crm::crm.leads.index_title') }}</h1><p>{{ __('crm::crm.leads.index_intro') }}</p></div>
    @if($canCreate)<a class="btn" href="{{ route('crm.leads.create') }}">{{ __('crm::crm.leads.create_action') }}</a>@endif
</header>
<form class="crm-search" method="get" action="{{ route('crm.leads.index') }}" role="search">
    <label class="sr-only" for="lead-search">{{ __('crm::crm.leads.search_label') }}</label>
    <input id="lead-search" name="q" value="{{ request('q') }}" type="search" maxlength="120" placeholder="{{ __('crm::crm.leads.search_placeholder') }}">
    <button type="submit" class="secondary">{{ __('crm::crm.common.search') }}</button>
</form>
<div class="crm-table">
    @if($leads->isEmpty())
        <div class="crm-empty"><strong>{{ __('crm::crm.leads.empty_title') }}</strong><p>{{ __('crm::crm.leads.empty_body') }}</p></div>
    @else
        <table><thead><tr><th>{{ __('crm::crm.leads.name') }}</th><th>{{ __('crm::crm.leads.contact') }}</th><th>{{ __('crm::crm.leads.status') }}</th><th>{{ __('crm::crm.leads.owner') }}</th><th>{{ __('crm::crm.leads.updated_label') }}</th><th><span class="sr-only">{{ __('crm::crm.common.actions') }}</span></th></tr></thead>
        <tbody>@foreach($leads as $lead)<tr>
            <td><a href="{{ route('crm.leads.show', $lead->id) }}"><strong>{{ $lead->name }}</strong></a></td>
            <td>{{ $lead->contact_name ?: '—' }}</td><td><span class="crm-status">{{ __('crm::crm.leads.statuses.'.$lead->status) }}</span></td>
            <td>{{ $lead->owner_name ?: __('crm::crm.common.unassigned') }}</td><td>{{ $lead->updated_at ? \Illuminate\Support\Carbon::parse($lead->updated_at)->format('d/m/Y') : '—' }}</td>
            <td><a href="{{ route('crm.leads.show', $lead->id) }}">{{ __('crm::crm.common.open') }}</a></td>
        </tr>@endforeach</tbody></table>
    @endif
</div>
@if($leads->hasPages())<div class="crm-pagination">{{ $leads->links() }}</div>@endif
@endsection
