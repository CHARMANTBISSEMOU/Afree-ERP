@extends('afree::layouts.app')
@section('page_title','Extensions disponibles | Afree-ERP')
@section('content')
<div class="breadcrumb"><a href="{{ route('afree.home') }}">Accueil</a> / Extensions</div>
<div class="pagehead extension-heading"><div><div class="eyebrow">Catalogue</div><h1>Télécharger les extensions</h1><p>Choisissez ce que vous souhaitez ajouter à votre espace.</p></div>
@if(count($modules))<span class="pill">{{ count($modules) }} {{ count($modules)===1?'extension disponible':'extensions disponibles' }}</span>@endif</div>
<div class="extension-grid">
@forelse($modules as $id=>$module)
@php($details=$flow->presentation($id))
<a class="extension-card" href="{{ route('afree.modules.details',$id) }}">
@include('afree::modules.extension-art',['extensionId'=>$id])
<div class="extension-card-copy">
<h2>{{ $module['name'] }}</h2><p>{{ $details['description'] }}</p><span class="extension-card-more">Voir la fiche <span aria-hidden="true">→</span></span>
</div>
</a>
@empty
<div class="paper extension-empty"><h2>Toutes les extensions sont installées</h2><p>Ouvrez-les dans le menu à gauche. Une extension désinstallée revient dans ce catalogue.</p></div>
@endforelse
</div>
@endsection