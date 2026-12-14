@extends('afree::layouts.app')
@section('page_title','Extensions installées | Afree-ERP')
@section('content')
<div class="pagehead">
  <div><h1>Extensions installées</h1><p>Choisissez l’extension à désinstaller. Rien n’est retiré avant votre confirmation.</p></div>
  <a class="quiet-link" href="{{ route('afree.modules.index') }}">Télécharger les extensions</a>
</div>
<div class="grid">
@forelse($extensions as $extension)
  <section class="dash-card">
    <h2>{{ $extension['name'] }}</h2>
    <a class="quiet-link" href="{{ route('afree.modules.removal', $extension['id']) }}">Désinstaller {{ $extension['name'] }}</a>
  </section>
@empty
  <p>Aucune extension installée pour le moment.</p>
@endforelse
</div>
<p>La fiche Organisation reste disponible et ne se désinstalle pas.</p>
@endsection
