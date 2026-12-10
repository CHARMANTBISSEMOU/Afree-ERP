@extends('afree::layouts.app')
@section('page_title','Inviter un utilisateur | Afree-ERP')
@section('content')
<div class="breadcrumb"><a href="{{ route('afree.module.page','afree_org') }}">Organisation</a> / Utilisateurs</div>
<div class="pagehead"><div><div class="eyebrow">Administration de l’organisation</div>
<h1>Inviter un utilisateur</h1><p>Donnez accès à Afree-ERP sans créer de dossier employé.</p></div></div>
<div class="paper" style="max-width:46rem">
@if($errors->any())<div class="error" role="alert"><ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
@if($delivery)
<div class="sample" role="status">
<h2>Invitation créée</h2><p>Aucun message n’a été envoyé. Pour tester sur ce PC, ouvrez le lien dans une fenêtre privée et saisissez le code.</p>
<label for="invite-link">Lien d’inscription</label><input id="invite-link" readonly value="{{ $delivery['url'] }}">
<p>Code à usage unique : <strong>{{ $delivery['code'] }}</strong>. Valable 24 heures.</p>
</div>
@endif
<form method="post" action="{{ route('afree.invite.store') }}">
@csrf
<label for="invite-channel">Canal souhaité</label>
<select id="invite-channel" name="channel"><option value="email" @selected(old('channel')!=='telegram')>E-mail</option><option value="telegram" @selected(old('channel')==='telegram')>Telegram</option></select>
<label for="invite-recipient">Adresse e-mail ou numéro international selon le canal choisi</label>
<input required id="invite-recipient" name="recipient" maxlength="255" value="{{ old('recipient') }}" placeholder="exemple@exemple.fr ou +237…">
<p>Essai local : utilisez des coordonnées fictives. L’envoi par e-mail et Telegram n’est pas configuré.</p>
<div class="buttons"><button type="submit">Créer l’invitation</button></div>
</form></div>
@endsection