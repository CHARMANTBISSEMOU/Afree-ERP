@extends('afree::layouts.app')
@section('page_title', $lead->name.' | Afree-ERP')
@section('content')
<style>
.crm-show-head{display:flex;justify-content:space-between;align-items:flex-start;gap:1rem;flex-wrap:wrap;margin-bottom:1rem}.crm-show-head h1{margin:.2rem 0}.crm-facts{display:grid;grid-template-columns:minmax(9rem,14rem) minmax(0,1fr);gap:.55rem 1rem;margin:0}.crm-facts dt{font-weight:700;color:var(--muted)}.crm-facts dd{margin:0;overflow-wrap:anywhere}.crm-show-card{padding:clamp(1rem,3vw,1.5rem);background:#fff;border:1px solid var(--line);border-radius:.85rem;margin-top:1rem}.crm-show-card h2{margin-bottom:.8rem}.crm-contact-actions{display:flex;gap:.55rem;flex-wrap:wrap;margin-top:1rem}@media(max-width:560px){.crm-facts{grid-template-columns:1fr;gap:.1rem}.crm-facts dd{margin-bottom:.55rem}}
</style>
<div class="breadcrumb"><a href="{{ route('crm.leads.index') }}">{{ __('crm::crm.leads.index_title') }}</a> / {{ $lead->name }}</div>
<header class="crm-show-head"><div><div class="eyebrow">{{ __('crm::crm.common.eyebrow') }}</div><h1>{{ $lead->name }}</h1><p><span class="pill">{{ __('crm::crm.leads.statuses.'.$lead->status) }}</span></p></div>
    <div class="crm-contact-actions" style="margin-top:0">
    @if($canReadOpportunities)<a class="btn secondary" href="{{ route('crm.opportunities.index', ['prospect' => $lead->id]) }}">{{ __('crm::crm.opportunities.index_title') }}</a>@endif
    @if($canUpdate)<a class="btn" href="{{ route('crm.leads.edit', $lead->id) }}">{{ __('crm::crm.leads.edit_action') }}</a>@endif
    @if($canConvert && $lead->converted_partner_id === null && $lead->status === 'qualified')<a class="btn" href="{{ route('crm.leads.conversion', $lead->id) }}">{{ __('crm::crm.conversion.action') }}</a>@endif
    @if(($canScheduleFollowup ?? false) && $lead->email && ! $lead->email_followup_opted_out && $lead->status !== 'disqualified')<a class="btn secondary" href="{{ route('crm.followups.create', $lead->id) }}">Programmer une relance e-mail</a>@endif
    </div>
</header>
@if($lead->converted_partner_id !== null)
<section class="crm-show-card" data-crm-customer><h2>{{ __('crm::crm.conversion.customer_section') }}</h2>
    <p>{{ __('crm::crm.conversion.converted_on', ['date' => $lead->converted_at ? \Illuminate\Support\Carbon::parse($lead->converted_at)->format('d/m/Y H:i') : '—']) }}</p>
    @if($customerUrl)
        <a class="btn secondary" href="{{ $customerUrl }}">{{ __('crm::crm.conversion.open_customer') }}</a>
    @else
        <p>{{ __('crm::crm.conversion.customer_not_accessible') }}</p>
    @endif
</section>
@endif
<section class="crm-show-card"><h2>{{ __('crm::crm.leads.identity_section') }}</h2><dl class="crm-facts">
    <dt>{{ __('crm::crm.leads.contact') }}</dt><dd>{{ $lead->contact_name ?: '—' }}</dd>
    <dt>{{ __('crm::crm.leads.source') }}</dt><dd>{{ $lead->source ?: '—' }}</dd>
    <dt>{{ __('crm::crm.leads.owner') }}</dt><dd>{{ $ownerName ?: __('crm::crm.common.unassigned') }}</dd>
    <dt>{{ __('crm::crm.leads.created_at') }}</dt><dd>{{ $lead->created_at ? \Illuminate\Support\Carbon::parse($lead->created_at)->format('d/m/Y H:i') : '—' }}</dd>
</dl>
    @if($canUpdateEmailOpposition)
        <form method="post" action="{{ route('crm.leads.email-opposition', $lead->id) }}">
            @csrf
            @method('PATCH')
            <input type="hidden" name="email_followup_opted_out" value="{{ $lead->email_followup_opted_out ? '0' : '1' }}">
            <button type="submit" class="secondary">{{ $lead->email_followup_opted_out ? 'Lever l’opposition' : 'Enregistrer l’opposition' }}</button>
        </form>
    @endif
</section>
<section class="crm-show-card"><h2>{{ __('crm::crm.leads.contact_section') }}</h2><dl class="crm-facts">
    <dt>{{ __('crm::crm.leads.email') }}</dt><dd>{{ $lead->email ?: '—' }}</dd>
    <dt>{{ __('crm::crm.leads.phone') }}</dt><dd>{{ $lead->phone ?: '—' }}</dd>
    <dt>Opposition aux relances e-mail</dt>
    <dd>{{ $lead->email_followup_opted_out ? 'Opposition enregistrée' : 'Aucune opposition enregistrée' }}</dd>
    <dt>{{ __('crm::crm.leads.whatsapp_phone') }}</dt><dd>{{ $lead->whatsapp_phone ?: '—' }}</dd>
</dl><div class="crm-contact-actions">
    @if($lead->phone)<a class="btn secondary" href="tel:{{ preg_replace('/[^+0-9]/', '', $lead->phone) }}">{{ __('crm::crm.leads.call_action') }}</a>@endif
    @if($lead->email)<a class="btn secondary" href="mailto:{{ $lead->email }}">{{ __('crm::crm.leads.email_action') }}</a>@endif
    @if(is_string($lead->whatsapp_phone) && preg_match('/^\+[1-9][0-9]{7,14}$/D', $lead->whatsapp_phone) === 1)
        <a class="btn secondary" href="https://wa.me/{{ ltrim($lead->whatsapp_phone, '+') }}" target="_blank" rel="noopener noreferrer">{{ __('crm::crm.leads.whatsapp_action') }}</a>
    @endif
</div></section>
<section class="crm-show-card"><h2>{{ __('crm::crm.leads.need_section') }}</h2><p style="white-space:pre-line">{{ $lead->need ?: '—' }}</p></section>
@endsection
