@extends('afree::layouts.app')
@section('page_title','Accueil | Afree-ERP')
@section('content')
<div class="pagehead dash-hero">
<div class="dash-art">@include('afree::layouts.erp-art')</div><div class="dash-hero-copy">
<div class="eyebrow">Vue d’ensemble</div><h1>Accueil</h1>
<p>Bienvenue, {{ auth()->user()->name }}.</p></div>
</div>
@if($showExtensionWelcome)
<section class="dash-card" aria-labelledby="extension-welcome-title" data-testid="extension-welcome" style="margin:0 0 1.1rem;padding:1rem 1.25rem;border-inline-start:4px solid #1f60a9">
  <h2 id="extension-welcome-title">Installez votre première extension</h2>
  <p>Ajoutez les fonctions dont votre entreprise a besoin.</p>
  <a href="{{ route('afree.modules.index') }}" style="display:inline-flex;align-items:center;gap:.6rem;padding:.7rem 1rem;border-radius:.65rem;background:#184c8d;color:#fff;text-decoration:none;font-weight:700">Télécharger les extensions</a>
</section>
@endif
@if($workflows)
<section aria-labelledby="workflows-title">
<h2 id="workflows-title" class="section-title">Parcours de travail</h2>
<p>Accédez aux étapes de votre activité, selon les extensions et vos droits.</p>
<div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(min(100%,16rem),1fr))">
@foreach($workflows as $id => $workflow)
<section class="dash-card" data-workflow="{{ $id }}" aria-labelledby="workflow-{{ $id }}" style="padding:1rem">
<h3 id="workflow-{{ $id }}" style="display:flex;align-items:center;gap:.6rem;margin:0 0 .7rem">
@include('afree::modules.photo-icon',['name' => $workflow['image'], 'size' => 36])
{{ $workflow['title'] }}</h3>
<ol style="margin:0;padding-inline-start:1.3rem">
@foreach($workflow['links'] as $link)
<li style="margin:.3rem 0"><a class="quiet-link" href="{{ $link['url'] }}">{{ $link['label'] }}</a></li>
@endforeach
</ol>
</section>
@endforeach
</div>
</section>
@elseif(!$showExtensionWelcome)
<p>Aucun parcours métier n’est accessible avec vos droits actuels.</p>
@endif
@endsection
