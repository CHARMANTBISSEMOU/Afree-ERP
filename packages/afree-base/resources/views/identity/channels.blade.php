@extends('afree::layouts.app')
@section('page_title','E-mail et Telegram | Afree-ERP')
@section('content')
<div class="breadcrumb"><a href="{{ route('afree.profile.settings') }}">Paramètres</a> / Administration</div>
<div class="pagehead"><div><div class="eyebrow">Organisation active</div>
<h1>E-mail et Telegram</h1><p>Enregistrez les paramètres de votre organisation. Ils ne déclenchent aucun envoi dans la version locale.</p></div></div>
<div class="paper" style="max-width:46rem">
@if($errors->any())<div class="error" role="alert"><ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
<form method="post" action="{{ route('afree.admin.channels.save') }}">
@csrf
<h2 class="section-title">Serveur d’e-mail (SMTP)</h2>
<label for="smtp_host">Serveur SMTP</label><input id="smtp_host" name="smtp_host" maxlength="253" value="{{ old('smtp_host',$fields['smtp_host']??'') }}">
<label for="smtp_port">Port</label><input type="number" id="smtp_port" name="smtp_port" min="1" max="65535" value="{{ old('smtp_port',$fields['smtp_port']??'') }}">
<label for="smtp_tls">Chiffrement de la connexion</label>
<select id="smtp_tls" name="smtp_tls"><option value="starttls" @selected(old('smtp_tls',$fields['smtp_tls']??'starttls')==='starttls')>STARTTLS</option><option value="tls" @selected(old('smtp_tls',$fields['smtp_tls']??'')==='tls')>TLS</option></select>
<label for="from_email">Adresse d’expédition</label><input type="email" id="from_email" name="from_email" value="{{ old('from_email',$fields['from_email']??'') }}">
<label for="smtp_username">Identifiant SMTP</label><input id="smtp_username" name="smtp_username" value="{{ old('smtp_username',$fields['smtp_username']??'') }}">
<label for="smtp_password">Mot de passe SMTP</label><input type="password" id="smtp_password" name="smtp_password" autocomplete="new-password" placeholder="{{ $smtpSaved?'Enregistré. Laissez vide pour conserver.':'Non configuré' }}">
<h2 class="section-title">Telegram</h2>
<label for="telegram_token">Jeton du bot Telegram</label><input type="password" id="telegram_token" name="telegram_token" autocomplete="new-password" placeholder="{{ $telegramSaved?'Enregistré. Laissez vide pour conserver.':'Non configuré' }}">
<p>Les secrets sont chiffrés et ne sont pas réaffichés. Ce réglage n’associe pas automatiquement un numéro à un destinataire Telegram.</p>
<div class="buttons"><button type="submit">Enregistrer la configuration</button></div>
</form></div>
@endsection