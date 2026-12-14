@extends('afree::layouts.app')
@section('page_title','Premier démarrage | Afree-ERP')
@section('content')
<div class="login-composition">
  <div class="login-art-panel">
    <div class="login-wordmark"><span aria-hidden="true">A</span> Afree-ERP</div>
    <div class="login-art-copy"><p>Bienvenue dans<br>Afree-ERP.</p><small>Configurez votre espace de travail.</small></div>
    @include('afree::layouts.erp-art')
  </div>
  <div class="login-form-panel">
    <div class="eyebrow">Configuration locale</div>
    <h1>Premier démarrage</h1>
    <p>Créez votre entreprise et votre premier compte administrateur. Ensuite, les autres comptes se créent sur invitation.</p>
    @if($errors->any())
      <ul class="error" role="alert">
        @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
      </ul>
    @endif
    <form method="post" action="{{ route('afree.first-start.create') }}">
      @csrf
      <label for="workspace">Identifiant de l’entreprise</label>
      <input id="workspace" name="workspace" value="{{ old('workspace') }}" placeholder="Papeterie-Centre" aria-describedby="workspace-help" minlength="2" maxlength="61" required>
      <small id="workspace-help">De 2 à 61 caractères. Commencez par une lettre, puis utilisez des lettres, des chiffres ou des tirets.</small>
      <label for="name">Votre nom</label>
      <input id="name" name="name" value="{{ old('name') }}" autocomplete="name" maxlength="120" required>
      <label for="email">Votre adresse e-mail de connexion</label>
      <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="username" maxlength="255" required>
      <label for="password">Choisissez votre mot de passe</label>
      <input id="password" name="password" type="password" minlength="12" autocomplete="new-password" aria-describedby="password-help" required>
      <small id="password-help" class="password-feedback" data-state="neutral" role="status"><span aria-hidden="true">○</span> <span class="password-feedback-text">Au moins 12 caractères.</span></small>
      <label for="password_confirmation">Confirmez votre mot de passe</label>
      <input id="password_confirmation" name="password_confirmation" type="password" minlength="12" autocomplete="new-password" aria-describedby="password-match" required>
      <small id="password-match" class="password-feedback" data-state="neutral" role="status"><span aria-hidden="true">○</span> <span class="password-feedback-text">Saisissez à nouveau le même mot de passe.</span></small>
      <button type="submit">Créer mon compte administrateur</button>
    </form>
  </div>
</div>
<style>
  .login-art-panel .erp-art-note { animation-iteration-count:1; }
  .password-feedback { display:block; margin:.25rem 0 .8rem; }
  .password-feedback [aria-hidden] { display:inline-block; min-width:1em; font-weight:800; }
  .password-feedback[data-state="invalid"] { color:#a4262c; }
  .password-feedback[data-state="valid"] { color:#16713c; }
</style>
<script id="afree-password-feedback">
(() => {
  const password = document.getElementById('password');
  const confirm = document.getElementById('password_confirmation');
  const policy = document.getElementById('password-help');
  const match = document.getElementById('password-match');

  function show(element, state, message) {
    element.dataset.state = state;
    element.querySelector('[aria-hidden]').textContent = {neutral:'○', invalid:'×', valid:'✓'}[state];
    const label = element.querySelector('.password-feedback-text');
    if (label.textContent !== message) label.textContent = message;
  }
  function update() {
    const value = password.value;
    const count = Array.from(value).length;
    const overLimit = new TextEncoder().encode(value).length > 72;
    if (!value) show(policy, 'neutral', 'Au moins 12 caractères.');
    else if (overLimit) show(policy, 'invalid', 'Mot de passe trop long pour être enregistré.');
    else if (count < 12) show(policy, 'invalid', (12-count) === 1 ? 'Il manque 1 caractère.' : 'Il manque ' + (12-count) + ' caractères.');
    else show(policy, 'valid', 'Mot de passe accepté.');

    if (!confirm.value) show(match, 'neutral', 'Saisissez à nouveau le même mot de passe.');
    else if (confirm.value !== value) show(match, 'invalid', 'Les mots de passe ne correspondent pas.');
    else show(match, 'valid', 'Les mots de passe correspondent.');
  }
  for (const input of [password, confirm]) {
    input.addEventListener('input', update);
    input.addEventListener('change', update);
  }
  window.addEventListener('pageshow', update);
  update();
})();
</script>
@endsection
