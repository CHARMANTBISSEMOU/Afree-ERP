@extends('afree::layouts.app')
@section('page_title','Adresse e-mail | Afree-ERP')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Compte personnel</div>
<h1>{{ $profile->email ? 'Modifier l’adresse e-mail' : 'Ajouter une adresse e-mail' }}</h1>
<p>Confirmez votre identité : cette adresse peut servir à la connexion.</p></div></div>
<div class="paper" style="max-width:46rem">
@if($errors->any())<div class="error" role="alert"><ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
<form method="post" action="{{ route('afree.profile.email.save') }}">
@csrf
<label for="profile-email">Adresse e-mail</label>
<input required type="email" id="profile-email" name="email" maxlength="255" autocomplete="email" value="{{ old('email',$profile->email) }}">
<label for="profile-password">Mot de passe actuel</label>
<input required type="password" id="profile-password" name="current_password" autocomplete="current-password">
<div class="buttons"><button type="submit">Enregistrer l’adresse</button><a class="quiet-link" href="{{ route('afree.profile.settings') }}">Annuler</a></div>
</form></div>
@endsection