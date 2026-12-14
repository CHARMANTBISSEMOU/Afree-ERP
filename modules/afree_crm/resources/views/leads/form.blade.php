@extends('afree::layouts.app')
@section('page_title', $title.' | Afree-ERP')
@section('content')
<style>
.crm-form{display:grid;gap:1rem;max-width:54rem}.crm-panel{padding:1.15rem;background:#fff;border:1px solid var(--line);border-radius:.8rem}.crm-panel h2{margin:0 0 .25rem}.crm-panel>p{margin:.2rem 0 .8rem}.crm-fields{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:.2rem 1rem}.crm-field{min-width:0}.crm-field input,.crm-field select,.crm-field textarea{width:100%;padding:.62rem .7rem;border:1px solid #90a4b9;border-radius:.45rem;background:#fff;font:inherit}.crm-field textarea{resize:vertical}.crm-field .error{display:block;margin-top:.25rem;padding:.35rem .5rem}.crm-help{display:block;color:var(--muted);font-size:.84rem;margin-top:.22rem}.crm-actions{display:flex;gap:.55rem;flex-wrap:wrap}.crm-required{color:#9b332b}@media(max-width:650px){.crm-fields{grid-template-columns:1fr}}
</style>
<div class="breadcrumb"><a href="{{ route('crm.leads.index') }}">{{ __('crm::crm.leads.index_title') }}</a> / {{ $title }}</div>
<header class="hero"><div class="eyebrow">{{ __('crm::crm.common.eyebrow') }}</div><h1>{{ $title }}</h1><p>{{ __('crm::crm.leads.form_intro') }}</p></header>
@if($errors->any())<div class="error" role="alert"><strong>{{ __('crm::crm.common.validation_error') }}</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<form class="crm-form" method="post" action="{{ $action }}">
    @csrf
    @if($lead)@method('PATCH')@endif
    <section class="crm-panel"><h2>{{ __('crm::crm.leads.identity_section') }}</h2><p>{{ __('crm::crm.leads.identity_hint') }}</p>
        <div class="crm-fields">
            <div class="crm-field"><label for="name">{{ __('crm::crm.leads.name') }} <span class="crm-required">*</span></label><input id="name" name="name" value="{{ old('name', $lead?->name) }}" maxlength="190" required autocomplete="organization"><small class="crm-help">{{ __('crm::crm.leads.name_help') }}</small>@error('name')<span class="error">{{ $message }}</span>@enderror</div>
            <div class="crm-field"><label for="contact_name">{{ __('crm::crm.leads.contact') }}</label><input id="contact_name" name="contact_name" value="{{ old('contact_name', $lead?->contact_name) }}" maxlength="190" autocomplete="name">@error('contact_name')<span class="error">{{ $message }}</span>@enderror</div>
            <div class="crm-field"><label for="source">{{ __('crm::crm.leads.source') }}</label><input id="source" name="source" value="{{ old('source', $lead?->source) }}" maxlength="120" placeholder="{{ __('crm::crm.leads.source_placeholder') }}">@error('source')<span class="error">{{ $message }}</span>@enderror</div>
            <div class="crm-field"><label for="owner_user_id">{{ __('crm::crm.leads.owner') }}</label><select id="owner_user_id" name="owner_user_id"><option value="" @selected((string) old('owner_user_id', $lead !== null ? $lead->owner_user_id : auth()->id()) === '')>{{ __('crm::crm.common.unassigned') }}</option>@foreach($members as $member)<option value="{{ $member->id }}" @selected((string) old('owner_user_id', $lead !== null ? $lead->owner_user_id : auth()->id()) === (string) $member->id)>{{ $member->name }}</option>@endforeach</select>@error('owner_user_id')<span class="error">{{ $message }}</span>@enderror</div>
            <div class="crm-field"><label for="status">{{ __('crm::crm.leads.status') }}</label><select id="status" name="status" required>@foreach(['new','contacted','qualified','disqualified'] as $status)<option value="{{ $status }}" @selected(old('status', $lead?->status ?? 'new') === $status)>{{ __('crm::crm.leads.statuses.'.$status) }}</option>@endforeach</select>@error('status')<span class="error">{{ $message }}</span>@enderror</div>
        </div>
    </section>
    <section class="crm-panel"><h2>{{ __('crm::crm.leads.contact_section') }}</h2><p>{{ __('crm::crm.leads.contact_hint') }}</p>
        <div class="crm-fields">
            <div class="crm-field"><label for="email">{{ __('crm::crm.leads.email') }}</label><input id="email" name="email" type="email" value="{{ old('email', $lead?->email) }}" maxlength="190" autocomplete="email">@error('email')<span class="error">{{ $message }}</span>@enderror</div>
            <div class="crm-field"><label for="phone">{{ __('crm::crm.leads.phone') }}</label><input id="phone" name="phone" type="tel" value="{{ old('phone', $lead?->phone) }}" maxlength="40" autocomplete="tel" placeholder="+237 6 70 00 00 00"><small class="crm-help">{{ __('crm::crm.leads.phone_help') }}</small>@error('phone')<span class="error">{{ $message }}</span>@enderror</div>
            <div class="crm-field"><label for="whatsapp_phone">{{ __('crm::crm.leads.whatsapp_phone') }}</label><input id="whatsapp_phone" name="whatsapp_phone" type="tel" value="{{ old('whatsapp_phone', $lead?->whatsapp_phone) }}" maxlength="40" placeholder="+237 6 70 00 00 00"><small class="crm-help">{{ __('crm::crm.leads.whatsapp_help') }}</small>@error('whatsapp_phone')<span class="error">{{ $message }}</span>@enderror</div>
        </div>
    </section>
    <section class="crm-panel"><h2>{{ __('crm::crm.leads.need_section') }}</h2><div class="crm-field"><label for="need">{{ __('crm::crm.leads.need') }}</label><textarea id="need" name="need" rows="4" maxlength="5000">{{ old('need', $lead?->need) }}</textarea>@error('need')<span class="error">{{ $message }}</span>@enderror</div></section>
    <div class="crm-actions"><a class="btn secondary" href="{{ $lead ? route('crm.leads.show', $lead->id) : route('crm.leads.index') }}">{{ __('crm::crm.common.cancel') }}</a><button type="submit">{{ $lead ? __('crm::crm.leads.save_changes') : __('crm::crm.leads.create_action') }}</button></div>
</form>
@endsection
