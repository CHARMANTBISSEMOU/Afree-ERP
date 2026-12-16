@extends('afree::layouts.app')
@section('page_title','Accueil | Afree-ERP')
@push('afree_head')
<link rel="stylesheet" href="{{ asset('css/afree-home-guide.css') }}?v=2">
<script src="{{ asset('js/afree-home-guide.js') }}?v=2" defer></script>
@endpush
@section('content')
<div class="pagehead dash-hero erp-home-hero">
<div class="dash-art">@include('afree::layouts.erp-art')</div><div class="dash-hero-copy">
<div class="eyebrow">Vue d’ensemble</div><h1>Accueil</h1>
<p>Bienvenue, {{ auth()->user()->name }}.</p>
<p class="erp-home-message">Afree-ERP vous aide à gérer votre entreprise, du premier produit au paiement.</p>
</div>
</div>
@if($showExtensionWelcome)
<section class="dash-card" aria-labelledby="extension-welcome-title" data-testid="extension-welcome" style="margin:0 0 1.1rem;padding:1rem 1.25rem;border-inline-start:4px solid #1f60a9">
  <h2 id="extension-welcome-title">Installez votre première extension</h2>
  <p>Ajoutez les fonctions dont votre entreprise a besoin.</p>
  <a href="{{ route('afree.modules.index') }}" style="display:inline-flex;align-items:center;gap:.6rem;padding:.7rem 1rem;border-radius:.65rem;background:#184c8d;color:#fff;text-decoration:none;font-weight:700">Télécharger les extensions</a>
</section>
@endif
@if($actions)
<section class="erp-home-actions" aria-labelledby="home-actions-title">
    <h2 id="home-actions-title" class="section-title">Que voulez-vous faire ?</h2>
    @if(isset($actions['product'], $actions['stock']))
    <p><strong>Pour démarrer votre stock :</strong> créez le produit s’il n’existe pas, puis enregistrez sa quantité. Déjà créé ? Passez directement à l’entrée de stock.</p>
    @else
    <p>Ouvrez directement le formulaire correspondant à votre tâche.</p>
    @endif
    <ul class="erp-home-action-list">
    @foreach($actions as $id => $action)
        <li><a class="erp-home-action" data-home-action="{{ $id }}" href="{{ $action['url'] }}" aria-labelledby="home-action-title-{{ $id }}" aria-describedby="home-action-description-{{ $id }}">
            @include('afree::modules.photo-icon', ['name' => $action['image'], 'size' => 48])
            <span><strong id="home-action-title-{{ $id }}">{{ $action['label'] }}</strong><small id="home-action-description-{{ $id }}">{{ $action['description'] }}</small></span>
            <span class="erp-home-arrow" aria-hidden="true">→</span>
        </a></li>
    @endforeach
    </ul>
</section>
@endif
@if($priorities)
<section class="erp-home-priorities" aria-labelledby="home-priorities-title" data-home-priorities>
    <h2 id="home-priorities-title" class="section-title">À traiter maintenant</h2>
    <ul class="erp-home-priority-list">
    @foreach($priorities as $priority)
        <li data-home-priority="{{ $priority['id'] }}">
            <h3>{{ $priority['title'] }}</h3>
            <p>{{ $priority['description'] }}</p>
            <a href="{{ $priority['url'] }}">{{ $priority['label'] }} <span aria-hidden="true">→</span></a>
        </li>
    @endforeach
    </ul>
</section>
@endif
@if($workflows)
<section class="erp-home-workflows" aria-labelledby="workflows-title" data-home-carousel>
    <header class="erp-home-workflows-header">
        <div>
            <h2 id="workflows-title" class="section-title">Parcours de travail</h2>
            <p>Retrouvez les écrans accessibles dans votre espace.</p>
        </div>
        @if(count($workflows) > 1)
        <div class="erp-home-carousel-controls" data-carousel-controls hidden>
            <button type="button" class="secondary" data-carousel-all aria-controls="home-workflow-panels">Tous les parcours</button>
        </div>
        @endif
    </header>
    @if(count($workflows) > 1)
    <div class="erp-home-carousel-navigation" data-carousel-navigation hidden>
        <button type="button" class="secondary" data-carousel-prev aria-label="Parcours précédent" aria-controls="home-workflow-panels">←</button>
        <span class="erp-home-position" data-carousel-position aria-hidden="true"></span>
        <button type="button" class="secondary" data-carousel-next aria-label="Parcours suivant" aria-controls="home-workflow-panels">→</button>
        <span class="erp-home-visually-hidden" data-carousel-status aria-live="polite"></span>
    </div>
    @endif
    <div id="home-workflow-panels" class="erp-home-panels" data-carousel-panels>
    @foreach($workflows as $id => $workflow)
        <section class="dash-card erp-home-panel" data-workflow="{{ $id }}" aria-labelledby="workflow-{{ $id }}">
            @php
                $illustration = match ($id) {
                    'approvisionnement' => 'afree_purchases',
                    'vente' => 'afree_sales',
                    'encaissement' => 'afree_billing',
                    'equipe' => 'afree_hr',
                    'pilotage' => 'afree_reports',
                    default => null,
                };
            @endphp
            <div class="erp-home-panel-image{{ $illustration ? '' : ' erp-home-panel-symbol' }}">
                @if($illustration)
                    <img src="{{ asset('images/afree/extensions/'.$illustration.'.webp') }}" width="544" height="306" alt="">
                @else
                    @include('afree::modules.photo-icon', ['name' => $workflow['image'], 'size' => 48])
                @endif
            </div>
            <div class="erp-home-panel-content">
                <h3 id="workflow-{{ $id }}">{{ $workflow['title'] }}</h3>
                <ol class="erp-home-workflow-links">
                @foreach($workflow['links'] as $link)
                    <li><a href="{{ $link['url'] }}">{{ $link['label'] }}</a></li>
                @endforeach
                </ol>
                <button type="button" class="secondary erp-home-help-button" data-workflow-help aria-controls="workflow-help-{{ $id }}" hidden>À quoi ça sert ?</button>
                <p class="erp-home-help" data-workflow-help-text id="workflow-help-{{ $id }}">{{ $workflow['description'] }}</p>
            </div>
        </section>
    @endforeach
    </div>
</section>
@elseif(!$showExtensionWelcome)
<p>Aucun parcours métier n’est accessible avec vos droits actuels.</p>
@endif
@endsection
