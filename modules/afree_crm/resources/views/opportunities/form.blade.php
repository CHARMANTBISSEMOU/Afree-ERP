@extends('afree::layouts.app')
@section('page_title', __('crm::crm.opportunities.'.($opportunity ? 'edit_title' : 'create_title')).' | Afree-ERP')
@section('content')
@include('crm::opportunities.styles')
<h1>{{ __('crm::crm.opportunities.'.($opportunity ? 'edit_title' : 'create_title')) }}</h1>
@if($errors->any())<div class="error" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<form class="crm-card" method="post" action="{{ $opportunity ? route('crm.opportunities.update', $opportunity->id) : route('crm.opportunities.store') }}">
    @csrf
    @if($opportunity)
        @method('PATCH')
        <p>{{ __('crm::crm.opportunities.lead') }} : <strong>{{ $opportunity->lead_name }}</strong></p>
    @else
        <div class="crm-field"><label for="lead_id">{{ __('crm::crm.opportunities.lead') }} *</label><select id="lead_id" name="lead_id" required><option value="">—</option>@foreach($leads as $lead)<option value="{{ $lead->id }}" @selected(old('lead_id', request('prospect')) === $lead->id)>{{ $lead->name }}</option>@endforeach</select></div>
    @endif
    <div class="crm-field"><label for="title">{{ __('crm::crm.opportunities.title') }} *</label><input id="title" name="title" maxlength="190" required value="{{ old('title', $opportunity?->title) }}"></div>
    <div class="crm-field"><label for="stage">{{ __('crm::crm.opportunities.stage') }}</label><select id="stage" name="stage">@foreach(\Afree\Crm\Http\Requests\OpportunityRequest::STAGES as $stage)<option value="{{ $stage }}" @selected(old('stage', $opportunity?->stage ?? 'new') === $stage)>{{ __('crm::crm.opportunities.stages.'.$stage) }}</option>@endforeach</select></div>
    <div class="crm-field"><label for="next_action">{{ __('crm::crm.opportunities.next_action') }}</label><input id="next_action" name="next_action" maxlength="190" value="{{ old('next_action', $opportunity?->next_action) }}"></div>
    <div class="crm-field"><label for="next_action_on">{{ __('crm::crm.opportunities.next_action_on') }}</label><input id="next_action_on" name="next_action_on" type="date" value="{{ old('next_action_on', $opportunity?->next_action_on ? \Illuminate\Support\Carbon::parse($opportunity->next_action_on)->format('Y-m-d') : '') }}"></div>
    <div class="crm-field"><label for="owner_user_id">{{ __('crm::crm.leads.owner') }}</label><select id="owner_user_id" name="owner_user_id"><option value="">{{ __('crm::crm.common.unassigned') }}</option>@foreach($members as $member)<option value="{{ $member->id }}" @selected((string) old('owner_user_id', $opportunity ? $opportunity->owner_user_id : auth()->id()) === (string) $member->id)>{{ $member->name }}</option>@endforeach</select></div>
    <div class="crm-field"><label for="result">{{ __('crm::crm.opportunities.result') }}</label><select id="result" name="result"><option value="">{{ __('crm::crm.opportunities.results.open') }}</option>@foreach(['won', 'lost'] as $result)<option value="{{ $result }}" @selected(old('result', $opportunity?->result) === $result)>{{ __('crm::crm.opportunities.results.'.$result) }}</option>@endforeach</select></div>
    <div class="crm-row"><a class="btn secondary" href="{{ $opportunity ? route('crm.opportunities.show', $opportunity->id) : route('crm.opportunities.index') }}">{{ __('crm::crm.common.cancel') }}</a><button type="submit">{{ __('crm::crm.opportunities.save') }}</button></div>
</form>
@endsection
