@extends('afree::layouts.app')
@section('page_title','Inscription sur invitation | Afree-ERP')
@section('content')
<div class="eyebrow">Invitation Afree-ERP</div>
<h1>{{ $verified ? 'Créer mon compte' : 'Vérifier mon invitation' }}</h1>
@if($errors->any())<div class="error" role="alert"><ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
@if($verified)
<p>Votre code est vérifié. Choisissez vos propres identifiants.</p>
<form method="post" action="{{ route('afree.invitation.register',$token) }}">
@csrf
<label for="enroll-name">Nom affiché</label><input required id="enroll-name" name="name" maxlength="120" autocomplete="name" value="{{ old('name') }}">
<label for="enroll-username">Identifiant de connexion</label><input required id="enroll-username" name="username" maxlength="60" autocomplete="username" value="{{ old('username') }}">
<label for="enroll-password">Mot de passe (12 caractères minimum)</label><input required id="enroll-password" type="password" name="password" minlength="12" autocomplete="new-password">
<label for="enroll-confirm">Confirmer le mot de passe</label><input required id="enroll-confirm" type="password" name="password_confirmation" minlength="12" autocomplete="new-password">
<div class="buttons"><button type="submit">Créer mon compte</button></div>
</form>
@else
<p>Saisissez les six chiffres de votre invitation. Le code expire après 24 heures.</p>
<form method="post" action="{{ route('afree.invitation.verify',$token) }}">
@csrf
<label for="invite-code">Code d’invitation</label>
<input required id="invite-code" name="invitation_code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6" pattern="[0-9]{6}">
<div class="buttons"><button type="submit">Vérifier le code</button></div>
</form>
@endif
@endsection