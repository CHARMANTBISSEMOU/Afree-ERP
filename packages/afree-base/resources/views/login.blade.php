@extends('afree::layouts.app')
@section('page_title','Connexion | Afree-ERP')
@section('content')
<div class="login-composition">
  <div class="login-art-panel">
    <div class="login-wordmark">@include('afree::layouts.brand-mark') Afree-ERP</div>
    <div class="login-art-copy"><p>Votre entreprise,<br>au même endroit.</p><small>Ventes, stocks et suivi de votre activité.</small></div>
    @include('afree::layouts.erp-art')
  </div>
  <div class="login-form-panel">
    <div class="eyebrow">Espace de travail</div>
    <h1>Connexion</h1>
    <p>Connectez-vous pour retrouver votre tableau de bord.</p>
    @if(session('module_status'))<p class="notice" role="status">{{ session('module_status') }}</p>@endif
    @if($errors->any())<p class="error" role="alert">{{ $errors->first() }}</p>@endif
    <form method="post" action="{{ route('afree.login') }}">
      @csrf
      <label for="identifiant">Adresse e-mail ou nom d’utilisateur</label>
      <p id="login-identifier-help">Utilisez l’adresse e-mail de votre compte ou le nom d’utilisateur choisi à l’inscription.</p>
      <input id="identifiant" name="identifiant" type="text" value="{{ old('identifiant') }}" autocomplete="username" aria-describedby="login-identifier-help" required>
      <label for="password">Mot de passe</label>
      <input id="password" name="password" type="password" autocomplete="current-password" required>
      <button type="submit">Se connecter</button>
    </form>
  </div>
</div>
@endsection