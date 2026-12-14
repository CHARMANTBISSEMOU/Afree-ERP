@extends('afree::layouts.app')
@section('page_title', $opportunity->title.' | Afree-ERP')
@section('content')
@include('crm::opportunities.styles')
<div class="breadcrumb"><a href="{{ route('crm.opportunities.index') }}">{{ __('crm::crm.opportunities.index_title') }}</a> / {{ $opportunity->title }}</div>
<header class="crm-head"><div><h1>{{ $opportunity->title }}</h1><p><span class="pill">{{ __('crm::crm.opportunities.results.'.($opportunity->result ?? 'open')) }}</span></p></div>
    @if($canUpdate)<a class="btn" href="{{ route('crm.opportunities.edit', $opportunity->id) }}">{{ __('crm::crm.opportunities.edit_action') }}</a>@endif
</header>
<section class="crm-card">
    <p>{{ __('crm::crm.opportunities.lead') }} : <a href="{{ route('crm.leads.show', $opportunity->lead_id) }}">{{ $opportunity->lead_name }}</a></p>
    <p>{{ __('crm::crm.opportunities.stage') }} : {{ __('crm::crm.opportunities.stages.'.$opportunity->stage) }}</p>
    <p>{{ __('crm::crm.opportunities.next_action') }} : {{ $opportunity->next_action ?: '—' }}@if($opportunity->next_action_on) ({{ \Illuminate\Support\Carbon::parse($opportunity->next_action_on)->format('d/m/Y') }})@endif</p>
    <p>{{ __('crm::crm.leads.owner') }} : {{ $opportunity->owner_name ?: __('crm::crm.common.unassigned') }}</p>
    @if($opportunity->closed_at)<p>{{ __('crm::crm.opportunities.closed_at') }} : {{ \Illuminate\Support\Carbon::parse($opportunity->closed_at)->format('d/m/Y') }}</p>@endif
</section>
<section class="crm-card"><h2>{{ __('crm::crm.activities.history') }}</h2>
    @if($canAddActivity)
        @if($errors->any())<div class="error" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        <form method="post" action="{{ route('crm.opportunities.activities.store', $opportunity->id) }}">
            @csrf
            <div class="crm-field"><label for="type">{{ __('crm::crm.activities.type') }}</label><select id="type" name="type">@foreach(\Afree\Crm\Http\Requests\ActivityRequest::TYPES as $type)<option value="{{ $type }}" @selected(old('type') === $type)>{{ __('crm::crm.activities.types.'.$type) }}</option>@endforeach</select></div>
            <div class="crm-field"><label for="occurred_at">{{ __('crm::crm.activities.occurred_at') }}</label><input id="occurred_at" name="occurred_at" type="datetime-local" required value="{{ old('occurred_at') }}"></div>
            <div class="crm-field"><label for="content">{{ __('crm::crm.activities.content') }}</label><textarea id="content" name="content" rows="3" maxlength="5000" required>{{ old('content') }}</textarea></div>
            <button type="submit">{{ __('crm::crm.activities.add') }}</button>
        </form>
    @endif
    <ul class="crm-history">
        @forelse($activities as $activity)
            <li><strong>{{ __('crm::crm.activities.types.'.$activity->type) }}</strong> — {{ \Illuminate\Support\Carbon::parse($activity->occurred_at)->format('d/m/Y H:i') }} — {{ $activity->author_name ?: '—' }}<p style="white-space:pre-line">{{ $activity->content }}</p></li>
        @empty
            <li>{{ __('crm::crm.activities.empty') }}</li>
        @endforelse
    </ul>
</section>
@endsection
