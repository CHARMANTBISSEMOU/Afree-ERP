@extends('afree::layouts.app')
@section('page_title',$pageTitle.' | Afree-ERP')
@section('content')
<div class="breadcrumb"><a href="{{ route('afree.home') }}">Vue d’ensemble</a> / @if($activeTab && $activeTab!==array_key_first($module['preview']['tabs']))<a href="{{ route('afree.module.page',$module['id']) }}">{{ $module['name'] }}</a> / @endif{{ $pageTitle }}</div>
@if($module['id']==='afree_partners' && $activeTab===null && \Illuminate\Support\Facades\Route::has('partners.customers.index') && \Illuminate\Support\Facades\Route::has('partners.suppliers.index'))
@include('afree::modules.partners-home')
@else
<div class="pagehead">
<div><div class="eyebrow">{{ $module['id']==='afree_org'?'Paramètres de l’entreprise':'Espace de travail' }}</div>
<h1>{{ $pageTitle }}</h1><p>{{ $details['description'] }}</p></div>
@if($module['id']==='afree_org' && app()->environment('local','testing') && app(\Afree\Base\Tenancy\OrganizationContext::class)->hasRole((int)auth()->id(),request()->attributes->get('organization_id'),'admin'))
<a class="btn" href="{{ route('afree.invite.index') }}">Inviter un utilisateur</a>
@elseif($module['id']==='afree_billing' && !$isTask)
<div class="buttons"><a class="btn secondary" href="{{ route('afree.invoice.pdf') }}">Générer le PDF d’exemple</a>
<a class="btn" href="{{ route('afree.module.page',[$module['id'],'creer-facture']) }}">Créer une facture</a></div>
@elseif(!$isTask && ($first=array_key_first($details['tasks'])) && isset($tools[$first]))
<a class="btn" href="{{ $tools[$first]['url'] }}">{{ $tools[$first]['label'] }}</a>
@endif
</div>
<div class="paper">
@if(!empty($catalogBlocked))
<p class="notice" role="status">Le Catalogue est actif, mais certaines fonctions ne sont pas accessibles avec votre rôle. Demandez les droits Catalogue correspondants à la personne qui administre Afree-ERP.</p>
@endif
@if(!$activeTab)
<div class="grid">@foreach($tools as $slug=>$tool)<a class="tile" href="{{ $tool['url'] }}"><h2>{{ $tool['label'] }}</h2><span class="more">Ouvrir →</span></a>@endforeach</div>
@else
<nav aria-label="Pages de {{ $module['name'] }}" class="tools afree-photo-shortcuts">@foreach($tools as $slug=>$tool)
@if(!$isTask && isset($details['tasks'][$slug])) @continue @endif
<a href="{{ $tool['url'] }}" @if($slug===$activeTab)aria-current="page"@endif>@include('afree::modules.photo-icon',['name' => $slug, 'moduleId' => $module['id'], 'size' => 24])<span>{{ $tool['label'] }}</span></a>@endforeach</nav>
@if($isTask)<div class="sample"><h2>{{ $activeTab==='creer-facture'?'Nouvelle facture':'Aperçu de l’action' }}</h2>
@if($activeTab==='creer-facture')
<label for="client-example">Client</label><input id="client-example" value="{{ \Afree\Base\Modules\PreviewInvoice::CUSTOMER }}" readonly>
<label for="amount-example">Montant</label><input id="amount-example" value="{{ \Afree\Base\Modules\PreviewInvoice::amount(\Afree\Base\Modules\PreviewInvoice::TOTAL) }}" readonly>
@endif
<p>Aucun document réel ne sera créé.</p></div>
@elseif($module['id']==='afree_billing' && $activeTab==='factures')
<div class="document-list"><table><thead><tr><th>Numéro</th><th>Client</th><th>Montant TTC</th><th>Statut</th></tr></thead>
<tbody><tr><td>EX-001</td><td>{{ \Afree\Base\Modules\PreviewInvoice::CUSTOMER }}</td><td>50 000 FCFA</td><td><span class="pill">Partiellement payée</span></td></tr></tbody></table></div>
@elseif($module['id']==='afree_partners' && $activeTab==='clients')
<div class="document-list"><table><thead><tr><th>Client</th><th>Type</th><th>État</th></tr></thead><tbody>
<tr><td>École Les Acacias</td><td>Établissement scolaire</td><td><span class="pill">Actif</span></td></tr>
<tr><td>Librairie du Marché</td><td>Commerce</td><td><span class="pill">Actif</span></td></tr>
</tbody></table></div>
@elseif($module['id']==='afree_hr' && $activeTab==='personnel')
<div class="document-list"><table><thead><tr><th>Employé</th><th>Équipe</th><th>État</th></tr></thead><tbody>
<tr><td>Camille F.</td><td>Magasin</td><td><span class="pill">En poste</span></td></tr>
<tr><td>Alex M.</td><td>Gestion</td><td><span class="pill">En poste</span></td></tr>
</tbody></table></div>
@else<div class="sample"><h2>Exemple</h2><p>{{ $example }}</p></div>@endif
@endif
@if(empty($catalogLive))
<p class="muted panel">{{ $module['id']==='afree_org'?'La fiche métier Organisation reste séparée.':'Données d’illustration. Les opérations métier ne sont pas activées.' }}</p>
@endif
@if($module['id']!=='afree_org' && app(\Afree\Base\Modules\ModuleLifecycle::class)->permitted((int)auth()->id(),request()->attributes->get('organization_id'),'afree.modules.manage'))
<div class="buttons"><a class="quiet-link" href="{{ route('afree.modules.removal',$module['id']) }}">Désinstaller cette extension</a></div>
@endif
</div>
@endif
@endsection
