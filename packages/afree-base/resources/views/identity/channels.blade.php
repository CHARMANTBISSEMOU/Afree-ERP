@extends('afree::layouts.app')
@section('page_title','E-mail et Telegram | Afree-ERP')
@section('content')
<div class="breadcrumb"><a href="{{ route('afree.profile.settings') }}">Paramètres</a> / Administration</div>
<div class="pagehead"><div><div class="eyebrow">Organisation active</div>
<h1>E-mail et Telegram</h1><p>Configurez les canaux de communication de votre organisation. Enregistrer ces paramètres n’envoie aucun message.</p></div></div>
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
<div class="buttons"><button type="submit">Enregistrer le serveur e-mail</button></div>
</form>
<hr>
<form method="post" action="{{ route('afree.admin.telegram.save') }}">
@csrf
<h2 class="section-title">Telegram : compte expéditeur, sans bot</h2>
<p>Récupérez l’API ID et l’API Hash dans <a href="https://my.telegram.org" rel="noreferrer" target="_blank">API development tools sur my.telegram.org</a>. N’utilisez pas de jeton de bot.</p>
<label for="telegram_api_id">API ID</label>
<input type="number" min="1" max="2147483647" required id="telegram_api_id" name="telegram_api_id" value="{{ old('telegram_api_id',$telegramApiId) }}">
<label for="telegram_api_hash">API Hash</label>
<input type="password" id="telegram_api_hash" name="telegram_api_hash" maxlength="32" autocomplete="new-password" placeholder="{{ $telegramApiHashSaved?'Enregistré. Laissez vide pour conserver.':'Secret fourni par Telegram' }}">
<label for="telegram_public_url">Adresse de l’application</label>
<input type="url" id="telegram_public_url" name="telegram_public_url" maxlength="255" placeholder="https://erp.example.org" value="{{ old('telegram_public_url',$telegramPublicUrl ?: $telegramLocalUrl) }}">
@if($telegramLocalUrl)
<p>Adresse de test : <code>{{ $telegramLocalUrl }}</code>. Un lien utilisant cette adresse s’ouvre uniquement sur ce PC.</p>
@endif
<p>Vous pouvez enregistrer l’API sans adresse si l’envoi est désactivé. Pour inviter des membres sur d’autres appareils, utilisez une adresse HTTPS qui leur est accessible.</p>
<label><input type="checkbox" name="telegram_active" value="1" @checked(old('telegram_active',$telegramEnabled))> Activer les invitations par Telegram</label>
<div class="buttons"><button type="submit">Enregistrer les paramètres Telegram</button></div>
</form>

@if($telegramApiHashSaved)
<hr>
<h2 class="section-title">Compte expéditeur</h2>
<p>{{ $telegramReady ? 'Compte expéditeur associé.' : 'API enregistrée. Le compte expéditeur n’est pas encore associé.' }}</p>
@if($telegramWebConnection)
<form method="post" action="{{ route('afree.admin.telegram.connect') }}">
@csrf
<input type="hidden" name="step" value="{{ $telegramConnectionStep }}">
@if($telegramConnectionStep === 'phone')
<label for="telegram_phone">Numéro de votre compte Telegram expéditeur</label>
<input id="telegram_phone" name="telegram_phone" type="tel" placeholder="+237…" inputmode="tel" autocomplete="tel" required>
<div class="buttons"><button type="submit">{{ $telegramReady ? 'Associer un autre compte' : 'Demander le code Telegram' }}</button></div>
@elseif($telegramConnectionStep === 'code')
<label for="telegram_login_code">Code de connexion reçu dans Telegram</label>
<input id="telegram_login_code" name="telegram_login_code" inputmode="numeric" autocomplete="one-time-code" maxlength="8" required>
<div class="buttons"><button type="submit">Vérifier le code</button></div>
@else
<label for="telegram_2fa_password">Mot de passe de vérification en deux étapes</label>
<input id="telegram_2fa_password" name="telegram_2fa_password" type="password" autocomplete="current-password" required>
<div class="buttons"><button type="submit">Associer le compte</button></div>
@endif
</form>
@if($telegramConnectionStep !== 'phone')
<form method="post" action="{{ route('afree.admin.telegram.connect') }}">@csrf
<button class="btn secondary" name="step" value="cancel" type="submit">Annuler la connexion</button>
</form>
@endif
@else
<p>Ouvrez Afree-ERP en HTTPS pour connecter le compte.</p>
@endif
@endif
</div>
@endsection