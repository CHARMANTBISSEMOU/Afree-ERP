@extends('afree::layouts.app')
@section('page_title',($hasDashboard?'Tableau de bord':'Accueil').' | Afree-ERP')
@section('content')
<div class="pagehead dash-hero">
<div class="dash-art">@include('afree::layouts.erp-art')</div><div class="dash-hero-copy">
<div class="eyebrow">Vue d’ensemble</div><h1>{{ $hasDashboard?'Tableau de bord':'Accueil' }}</h1>
<p>Bienvenue, {{ auth()->user()->name }}.</p></div>
@if($hasDashboard)<span class="pill">Données d’illustration</span>@endif</div>
@if($hasDashboard)
<div class="grid" aria-label="Indicateurs">
@if(isset($visible['afree_billing']))
@foreach(['Facturé'=>\Afree\Base\Modules\PreviewInvoice::TOTAL,'Encaissé'=>\Afree\Base\Modules\PreviewInvoice::PAID,'À recevoir'=>\Afree\Base\Modules\PreviewInvoice::TOTAL-\Afree\Base\Modules\PreviewInvoice::PAID] as $label=>$value)
<section class="dash-card"><span class="metric-label">{{ $label }}</span><strong class="metric-number">{{ \Afree\Base\Modules\PreviewInvoice::amount($value) }}</strong><span class="metric-note">Facture exemple EX-001</span></section>
@endforeach
@else<section class="dash-card"><h2>Facturation</h2><p>Données indisponibles dans votre espace.</p></section>@endif
@if(isset($visible['afree_stock']))
<section class="dash-card"><span class="metric-label">Cahiers disponibles</span><strong class="metric-number">6</strong><a class="quiet-link" href="{{ route('afree.module.page',['afree_stock','disponibilites']) }}">Voir les quantités</a></section>
@endif
</div>
@endif
@if($shortcuts)
<h2 class="section-title">Actions rapides</h2>
<div class="dash-quick">
@foreach($shortcuts as $link)
<a class="quick-link" href="{{ route('afree.module.page',[$link['module'],$link['tab']]) }}">
@include('afree::modules.icon',['icon'=>$link['icon']])<span><strong>{{ $link['label'] }}</strong><small>{{ $link['hint'] }}</small></span></a>
@endforeach
</div>
@endif

@endsection
