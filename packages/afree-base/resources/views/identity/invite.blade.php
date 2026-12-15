@extends('afree::layouts.app')
@section('page_title','Invitations | Afree-ERP')
@section('content')
<div class="breadcrumb"><a href="{{ route('afree.module.page','afree_org') }}">Organisation</a> / Invitations</div>
<div class="pagehead"><div><div class="eyebrow">Administration de l’organisation</div>
<h1>Invitations</h1><p>Donnez accès à Afree-ERP sans créer de dossier employé.</p></div></div>
<div class="paper" style="max-width:46rem">
@if($errors->any())<div class="error" role="alert"><ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
<form method="post" action="{{ route('afree.invite.store') }}">
@csrf
<label for="invite-channel">Canal souhaité</label>
<select id="invite-channel" name="channel">@if(app()->environment('local','testing'))<option value="email" @selected(old('channel')!=='telegram')>E-mail</option>@endif<option value="telegram" @selected(old('channel')==='telegram')>Telegram</option></select>
<label for="invite-recipient">Adresse e-mail ou numéro international selon le canal choisi</label>
<input required id="invite-recipient" name="recipient" maxlength="255" value="{{ old('recipient') }}" placeholder="exemple@exemple.fr ou +237…">
@if($telegramConfigured && !$telegramEnabled)
<p>Les réglages Telegram sont enregistrés, mais l’envoi est désactivé.</p>
@elseif($telegramEnabled && $telegramConfigured && !$telegramAccountLinked)
<p>L’API Telegram est enregistrée. <a href="{{ route('afree.admin.channels') }}">Associez le compte expéditeur</a> avant de pouvoir envoyer une invitation.</p>
@elseif($telegramEnabled)
<p>Telegram envoie l’invitation depuis le compte dédié. Vérifiez le numéro international du destinataire avant de valider.</p>
@else
<p>Essai local : utilisez des coordonnées fictives. L’envoi par e-mail et Telegram n’est pas configuré.</p>
@endif
<div class="buttons"><button type="submit">Créer l’invitation</button></div>
</form></div>

<section class="paper" style="margin-top:1rem" aria-labelledby="invite-history-title">
<h2 id="invite-history-title">Invitations créées</h2>
<p>Le lien ouvre l’inscription associée au destinataire. Le code à six chiffres, valable 24 heures et à usage unique, permet de vérifier l’invitation.</p>
@if($invitations->isEmpty())
    <p>Aucune invitation pour le moment.</p>
@else
    <div class="document-list">
    <table>
        <thead><tr><th scope="col">Destinataire</th><th scope="col">Canal</th><th scope="col">État</th><th scope="col">Envoi Telegram</th><th scope="col">Expire le</th><th scope="col">Lien et code</th></tr></thead>
        <tbody>
        @foreach($invitations as $invitation)
            <tr>
                <td>{{ $invitation->recipient }}</td>
                <td>{{ $invitation->channel === 'email' ? 'E-mail' : 'Telegram' }}</td>
                <td>{{ $invitation->status }}</td>
                <td>{{ $invitation->channel === 'telegram' ? $invitation->telegram_delivery : '—' }}</td>
                <td>{{ $invitation->expires_at_display }}</td>
                <td>
                    @if($invitation->preview)
                        <details>
                            <summary>Afficher le code et le lien</summary>
                            <p>Code : <strong><code>{{ $invitation->preview['code'] }}</code></strong></p>
                            <label for="invite-url-{{ $invitation->id }}">Lien d’inscription</label>
                            <input id="invite-url-{{ $invitation->id }}" readonly value="{{ $invitation->preview['url'] }}">
                        </details>
                    @elseif($invitation->status === 'En attente')
                        Non disponible
                    @else
                        <span aria-label="Code indisponible">—</span>
                    @endif
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
    </div>
    <div class="buttons" aria-label="Pages des invitations">
        @if($invitations->previousPageUrl())<a class="btn secondary" href="{{ $invitations->previousPageUrl() }}">Page précédente</a>@endif
        @if($invitations->nextPageUrl())<a class="btn secondary" href="{{ $invitations->nextPageUrl() }}">Page suivante</a>@endif
    </div>
@endif
</section>
@endsection
