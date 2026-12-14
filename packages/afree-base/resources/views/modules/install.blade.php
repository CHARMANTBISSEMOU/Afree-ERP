@extends('afree::layouts.app')
@section('page_title','Installer '.$module['name'].' | Afree-ERP')
@section('content')
<div class="breadcrumb"><a href="{{ route('afree.modules.index') }}">Extensions disponibles</a> / {{ $module['name'] }}</div>
<div class="paper">
<div class="extension-install-art">@include('afree::modules.extension-art',['extensionId'=>$module['id']])</div>
<div class="eyebrow">Fiche extension · Version {{ $module['version'] }}</div>
<h1>{{ $module['name'] }}</h1><p>{{ $details['description'] }}</p>
@if($missing)
<section class="alert {{ $errors->has('module') ? 'danger' : '' }}" @if($errors->has('module'))role="alert"@endif>
<h2>Installez d’abord ces extensions</h2>
<p>{{ $module['name'] }} en a besoin pour fonctionner. Vous pouvez installer le tout en un clic ou ouvrir la fiche d’un prérequis ci-dessous.</p>
<ul>@foreach($missing as $id=>$required)<li><a href="{{ route('afree.modules.details',$id) }}"><strong>{{ $required['name'] }}</strong></a></li>@endforeach</ul>
</section>
@else
<p class="notice">extension. Tous’extension.</p>
@if($errors->has('module'))<p class="error" role="alert">{{ $errors->first('module') }}</p>@endif
@endif

<div class="panel"><form id="extension-install" method="post" action="{{ route('afree.modules.install',$module['id']) }}">
@csrf
@if($missing)
<input type="hidden" name="install_stamp" value="{{ $installStamp }}">
<button type="submit">Tout installer</button>
<p>Ordre d’installation : {{ implode(' → ', array_column($plan,'name')) }}.</p>
@else
<button type="submit">Télécharger et installer</button>
@endif
</form></div>
<section id="installation-progress" class="install-progress" hidden aria-label="Progression de l’installation">
<div class="install-track" aria-hidden="true"></div>
<h2>Installation de {{ $module['name'] }}</h2>
<ol aria-label="Étapes">
<li data-step="checking">Vérifier les prérequis</li>
<li data-step="downloading">Récupérer le paquet</li>
<li data-step="installing">Installer et activer</li>
</ol>
<p id="installation-message" role="status" aria-live="polite"></p>
<div class="buttons"><a class="btn" id="installation-open" hidden>Ouvrir l’extension</a>
<a class="btn secondary" id="installation-close" href="{{ route('afree.modules.index') }}" hidden>Fermer</a></div>
</section>
<script>{!! file_get_contents(public_path('afree-install.js')) !!}</script>
</div>
@endsection
