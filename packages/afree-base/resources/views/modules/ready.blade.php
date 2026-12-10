@extends('afree::layouts.app')
@section('page_title','Extension prête | Afree-ERP')
@section('content')
<div class="paper" style="max-width:38rem"><div class="eyebrow">Installation terminée</div>
<h1>{{ $module['name'] }} est prête</h1>
<p>Vous pouvez ouvrir l’extension maintenant ou revenir au catalogue. Elle restera disponible dans votre espace.</p>
<div class="buttons"><a class="btn" href="{{ route('afree.module.page',$module['id']) }}">Ouvrir l’extension</a>
<a class="btn secondary" href="{{ route('afree.modules.index') }}">Fermer</a></div>
</div>
@endsection
