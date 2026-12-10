@extends('afree::layouts.app')
@section('page_title','Désinstaller '.$module['name'].' | Afree-ERP')
@section('content')
<div class="breadcrumb"><a href="{{ route('afree.module.page',$module['id']) }}">{{ $module['name'] }}</a> / Désinstallation</div>
<div class="paper">
<div class="eyebrow">Extensions installées</div><h1>Désinstaller {{ $module['name'] }}</h1>
@if($errors->any())<p class="error" role="alert">{{ $errors->first() }}</p>@endif
@if($dependents)
<section class="alert"><h2>Désinstallez d’abord les extensions qui utilisent {{ $module['name'] }}</h2>
<p>Elles en ont besoin pour fonctionner. Vous pouvez les ouvrir une à une ou désinstaller ensemble uniquement celles de la liste et {{ $module['name'] }}.</p>
<ul>@foreach($dependents as $id=>$entry)<li><a href="{{ route('afree.modules.removal',$id) }}"><strong>{{ $entry['name'] }}</strong></a></li>@endforeach</ul>
</section>
@endif
<p>Les extensions retirées disparaissent du menu et redeviennent disponibles dans le catalogue. Leurs données sont conservées. Organisation n’est jamais retirée.</p>
<form method="post" action="{{ route('afree.modules.remove',$module['id']) }}">
@csrf
<input type="hidden" name="stamp" value="{{ $stamp }}">
@if($dependents)<input type="hidden" name="cascade" value="1">@endif
<label class="checkline"><input type="checkbox" name="confirmed" value="1" required>Je confirme le retrait @if($dependents)des extensions listées et de {{ $module['name'] }}@else de {{ $module['name'] }}@endif.</label>
<div class="buttons"><a href="{{ route('afree.module.page',$module['id']) }}" class="btn secondary">Annuler</a>
<button type="submit" class="danger">{{ $dependents?'Tout désinstaller ('.(count($dependents)+1).' extensions)':'Désinstaller cette extension' }}</button></div>
</form></div>
@endsection
