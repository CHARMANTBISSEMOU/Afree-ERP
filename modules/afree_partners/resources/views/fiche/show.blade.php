{{-- Fichier d'affichage d'une fiche existante : identité, état, coordonnées et actions autorisées.
     Les onglets Contacts / Adresses (M2-B) et l'alerte doublons (M2-D)
     s'affichent dès que leurs vues existent : partners::fiche.tabs.contacts, partners::fiche.tabs.addresses,
     partners::fiche.alerts.duplicates. Chaque vue reçoit $partner. --}}
@extends('afree::layouts.app')
@section('page_title', $partner->name.' | Afree-ERP')
@section('content')
@php($p = 'partners::partners.')
@include('partners::directory.styles')
<div class="pt-workspace">
<style>.partner-facts{display:grid;grid-template-columns:minmax(9rem,15rem) 1fr;gap:.5rem 1.2rem;margin:0}.partner-facts dt{font-weight:650;color:var(--muted)}.partner-facts dd{margin:0;overflow-wrap:anywhere}@media(max-width:560px){.partner-facts{grid-template-columns:1fr;gap:.15rem}.partner-facts dd{margin-bottom:.6rem}}</style>
@php($missing = '<span class="muted">'.e(__($p.'not_provided')).'</span>')
<div class="breadcrumb"><a href="{{ route('afree.home') }}">{{ __($p.'home') }}</a> / <a href="{{ route($canReadCustomer ? 'partners.customers.index' : 'partners.suppliers.index') }}">{{ $canReadCustomer ? 'Clients' : 'Fournisseurs' }}</a> / {{ $partner->name }}</div>
<header class="pt-hero {{ $partner->is_supplier && !$partner->is_customer ? 'pt-supplier' : '' }}">
<div><div class="eyebrow">{{ __($p.'show.eyebrow') }} · {{ $partner->reference }}</div>
<h1>{{ $partner->name }}</h1>
<p>@foreach($partner->roles() as $r)<span class="pill" data-role="{{ $r }}">{{ __($p.'role.'.$r) }}</span> @endforeach
<span class="pill" data-status="{{ $partner->status->value }}">{{ __($p.'status.'.$partner->status->value) }}</span></p></div>
<div class="buttons">
@if($canStartQuote)<a class="btn btn-primary" href="{{ route('sales.quotes.create', ['customer_id' => $partner->id]) }}">{{ __($p.'show.start_quote') }}</a>@endif
@if($canUpdate)<a class="btn" href="{{ route('partners.edit', $partner->id) }}">{{ __($p.'show.edit') }}</a>@endif
@if($canArchive)
@if($partner->isArchived())
<form method="post" action="{{ route('partners.reactivate', $partner->id) }}">@csrf<button type="submit" class="secondary">{{ __($p.'show.reactivate') }}</button></form>
@else
<form method="post" action="{{ route('partners.archive', $partner->id) }}" onsubmit="return confirm(@js(__($p.'show.archive_confirm')))">@csrf<button type="submit" class="danger">{{ __($p.'show.archive') }}</button></form>
@endif
@endif
</div></header>
@if($errors->any())<div class="error" role="alert"><ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
@if($partner->isArchived())<div class="alert" role="status"><p>{{ __($p.'show.archived_notice', ['date' => $partner->archived_at->format('d/m/Y')]) }}</p></div>@endif
@if(view()->exists('partners::fiche.alerts.duplicates'))@include('partners::fiche.alerts.duplicates', ['partner' => $partner])@endif
<nav class="tools afree-photo-shortcuts" aria-label="{{ __($p.'show.eyebrow') }}">
<a href="#resume" aria-current="page">@includeIf('afree::modules.photo-icon',['name' => 'resume', 'size' => 24])<span>{{ __($p.'tabs.summary') }}</span></a>
<a href="#contacts">@includeIf('afree::modules.photo-icon',['name' => 'contacts', 'size' => 24])<span>{{ __($p.'tabs.contacts') }}</span></a>
@if($history !== [])<a href="#historique"><span>{{ __('partners::history.title') }}</span></a>@endif
<a href="#adresses">@includeIf('afree::modules.photo-icon',['name' => 'adresses', 'size' => 24])<span>{{ __($p.'tabs.addresses') }}</span></a>
</nav>
<div class="paper" id="resume">
{{-- Identité et statut : ces informations sont communes aux parcours client et fournisseur. --}}
<h2>{{ __($p.'show.identity') }}</h2>
<dl class="partner-facts">
<dt>{{ __($p.'fields.reference') }}</dt><dd>{{ $partner->reference }}</dd>
<dt>{{ __($p.'fields.kind') }}</dt><dd>{{ __($p.'kind.'.$partner->kind->value) }}</dd>
<dt>{{ __($p.'fields.trade_name') }}</dt><dd>{!! $partner->trade_name !== null ? e($partner->trade_name) : $missing !!}</dd>
<dt>{{ __($p.'fields.tax_id') }}</dt><dd>{!! $partner->tax_id !== null ? e($partner->tax_id) : $missing !!}</dd>
@if($showSalesRep ?? false)<dt>{{ __('partners::sales_rep.label') }}</dt><dd data-sales-rep-value>{!! ($salesRep ?? null) !== null ? e($salesRep->name.($salesRep->email ? ' ('.$salesRep->email.')' : '')) : $missing !!}</dd>@endif
<dt>{{ __($p.'fields.created_at') }}</dt><dd>{{ $partner->created_at?->format('d/m/Y') }}</dd>
</dl>
{{-- Coordonnées générales puis courriels de facturation/commande selon les droits du rôle. --}}
<h2 class="section-title">{{ __($p.'show.contact') }}</h2>
<dl class="partner-facts">
<dt>{{ __($p.'fields.email') }}</dt><dd>{!! $partner->email !== null ? '<a href="mailto:'.e($partner->email).'">'.e($partner->email).'</a>' : $missing !!}</dd>
<dt>{{ __($p.'fields.phone') }}</dt><dd>{!! $partner->phone !== null ? e($partner->phone) : $missing !!}</dd>
<dt>{{ __($p.'fields.website') }}</dt><dd>{!! $partner->website !== null ? '<a href="'.e($partner->website).'" rel="noopener noreferrer" target="_blank">'.e($partner->website).'</a>' : $missing !!}</dd>
</dl>
@if($canReadCustomer && $partner->customer_billing_email)
    <h2 class="section-title">Ventes et facturation</h2><dl class="partner-facts"><dt>E-mail de facturation</dt><dd>{{ $partner->customer_billing_email }}</dd></dl>
@endif
@if($canReadSupplier && $partner->supplier_order_email)
    <h2 class="section-title">Achats et commandes</h2><dl class="partner-facts"><dt>E-mail pour les commandes</dt><dd>{{ $partner->supplier_order_email }}</dd></dl>
@endif
@if($partner->notes !== null)<h2 class="section-title">{{ __($p.'fields.notes') }}</h2><p style="white-space:pre-line">{{ $partner->notes }}</p>@endif
</div>
<section class="paper" id="contacts" style="margin-top:1rem"><h2>{{ __($p.'tabs.contacts') }}</h2>
@if(view()->exists('partners::fiche.tabs.contacts'))@include('partners::fiche.tabs.contacts', ['partner' => $partner])@else<p class="muted">{{ __($p.'tabs.coming_soon') }}</p>@endif
</section>
<section class="paper" id="adresses" style="margin-top:1rem"><h2>{{ __($p.'tabs.addresses') }}</h2>
@if(view()->exists('partners::fiche.tabs.addresses'))@include('partners::fiche.tabs.addresses', ['partner' => $partner])@else<p class="muted">{{ __($p.'tabs.coming_soon') }}</p>@endif
</section>
</div>
@if($history !== [])
    @include('partners::fiche.history', ['history' => $history])
@endif
@endsection
