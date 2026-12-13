@extends('afree::layouts.app')
@section('page_title', __('crm::crm.conversion.title').' | Afree-ERP')
@section('content')
<style>
.crm-form{display:grid;gap:1rem;max-width:54rem}.crm-panel{padding:1.15rem;background:#fff;border:1px solid var(--line);border-radius:.8rem}.crm-panel h2{margin:0 0 .25rem}.crm-panel>p{margin:.2rem 0 .8rem}.crm-fields{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:.2rem 1rem}.crm-field{min-width:0}.crm-field input,.crm-field select{width:100%;padding:.62rem .7rem;border:1px solid #90a4b9;border-radius:.45rem;background:#fff;font:inherit}.crm-help{display:block;color:var(--muted);font-size:.84rem;margin-top:.22rem}.crm-candidates{list-style:none;margin:0;padding:0;display:grid;gap:.5rem}.crm-candidates li{display:flex;justify-content:space-between;align-items:center;gap:.8rem;flex-wrap:wrap;padding:.7rem .8rem;border:1px solid var(--line);border-radius:.6rem}.crm-candidates form{margin:0}.crm-actions{display:flex;gap:.55rem;flex-wrap:wrap;margin-top:.8rem}@media(max-width:650px){.crm-fields{grid-template-columns:1fr}}
</style>
@php($problem = session('crm_conversion_problem'))
<div class="breadcrumb"><a href="{{ route('crm.leads.index') }}">{{ __('crm::crm.leads.index_title') }}</a> / <a href="{{ route('crm.leads.show', $lead->id) }}">{{ $lead->name }}</a> / {{ __('crm::crm.conversion.title') }}</div>
<header class="hero"><div class="eyebrow">{{ __('crm::crm.common.eyebrow') }}</div><h1>{{ __('crm::crm.conversion.title') }}</h1><p>{{ __('crm::crm.conversion.intro', ['name' => $lead->name]) }}</p></header>

@if($errors->any())<div class="error" role="alert"><strong>{{ __('crm::crm.common.validation_error') }}</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

@if(is_array($problem))
<div class="error" role="alert" data-outcome="{{ $problem['outcome'] }}">
    <strong>{{ __('crm::crm.conversion.'.$problem['outcome']) }}</strong>
    @if($problem['customer_url'])
        <p><a href="{{ $problem['customer_url'] }}">{{ __('crm::crm.conversion.open_customer') }}</a></p>
    @endif
    @if($problem['outcome'] === 'duplicate_tax_id' && $problem['customer_id'])
        <form method="post" action="{{ route('crm.leads.convert', $lead->id) }}">
            @csrf
            <input type="hidden" name="mode" value="existing">
            <input type="hidden" name="partner_id" value="{{ $problem['customer_id'] }}">
            <button class="btn" type="submit">{{ __('crm::crm.conversion.link_this_customer') }}</button>
        </form>
    @endif
</div>
@endif

@if($lead->status !== 'qualified')
    <section class="crm-panel"><p>{{ __('crm::crm.conversion.not_convertible') }}</p>
        <a class="btn secondary" href="{{ route('crm.leads.show', $lead->id) }}">{{ __('crm::crm.common.cancel') }}</a></section>
@else
<div class="crm-form">
    <section class="crm-panel"><h2>{{ __('crm::crm.conversion.candidates_title') }}</h2><p>{{ __('crm::crm.conversion.candidates_hint') }}</p>
        @if($candidates === [])
            <p>{{ __('crm::crm.conversion.no_candidates') }}</p>
        @else
            <ul class="crm-candidates">
                @foreach($candidates as $candidate)
                    <li><span><strong>{{ $candidate->name }}</strong> · {{ $candidate->reference }} · <a href="{{ $customerUrl($candidate->id) }}" target="_blank" rel="noopener">{{ __('crm::crm.conversion.open_customer') }}</a></span>
                        <form method="post" action="{{ route('crm.leads.convert', $lead->id) }}">
                            @csrf
                            <input type="hidden" name="mode" value="existing">
                            <input type="hidden" name="partner_id" value="{{ $candidate->id }}">
                            <button class="btn secondary" type="submit">{{ __('crm::crm.conversion.use_this_customer') }}</button>
                        </form></li>
                @endforeach
            </ul>
        @endif
    </section>

    <form class="crm-panel" method="post" action="{{ route('crm.leads.convert', $lead->id) }}">
        @csrf
        <input type="hidden" name="mode" value="create">
        <h2>{{ __('crm::crm.conversion.create_title') }}</h2><p>{{ __('crm::crm.conversion.create_hint') }}</p>
        <div class="crm-fields">
            <div class="crm-field"><label for="kind">{{ __('crm::crm.conversion.kind') }}</label>
                <select id="kind" name="kind">
                    <option value="company" @selected(old('kind', 'company') === 'company')>{{ __('crm::crm.conversion.kinds.company') }}</option>
                    <option value="individual" @selected(old('kind') === 'individual')>{{ __('crm::crm.conversion.kinds.individual') }}</option>
                </select></div>
            <div class="crm-field"><label for="tax_id">{{ __('crm::crm.conversion.tax_id') }}</label>
                <input id="tax_id" name="tax_id" value="{{ old('tax_id') }}" maxlength="50"><small class="crm-help">{{ __('crm::crm.conversion.tax_id_help') }}</small></div>
        </div>
        <div class="crm-actions">
            <button class="btn" type="submit">{{ __('crm::crm.conversion.create_action') }}</button>
            <a class="btn secondary" href="{{ route('crm.leads.show', $lead->id) }}">{{ __('crm::crm.common.cancel') }}</a>
        </div>
    </form>
</div>
@endif
@endsection
