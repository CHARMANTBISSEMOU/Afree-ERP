@extends('afree::layouts.app')

@section('page_title', 'Paramètres CRM — E-mail')

@section('content')
<div class="breadcrumb">Paramètres CRM / E-mail</div>
<h1>E-mail</h1>
<div class="paper">
    @if(session('status'))
        <p class="notice" role="status">{{ session('status') }}</p>
    @endif
    @if($errors->any())
        <ul class="error" role="alert">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif

    @if($ready)
        <p><strong>Configuration validée.</strong> La livraison à une boîte de test reste à vérifier.</p>
    @elseif($saved)
        <p><strong>Configuration à revoir.</strong> Le profil ou l’expéditeur enregistré n’est plus autorisé.</p>
    @else
        <p><strong>Envoi non configuré.</strong></p>
    @endif

    @if($profiles === [])
        <p>Demandez à l’équipe de déploiement d’autoriser un profil pour cette organisation.</p>
    @else
        <form method="post" action="{{ route('crm.settings.email.update') }}">
            @csrf
            @method('PUT')
            <label for="profile">Profil de transport</label>
            <select id="profile" name="profile" required>
                <option value="">Choisir un profil</option>
                @foreach($profiles as $id => $label)
                    <option value="{{ $id }}" @selected(($saved->profile ?? null) === $id)>{{ $label }}</option>
                @endforeach
            </select>
            <label for="from_email">Adresse d’expédition</label>
            <select id="from_email" name="from_email" required>
                <option value="">Choisir une adresse</option>
                @foreach($senders as $sender)
                    <option value="{{ $sender }}" @selected(($saved->from_email ?? null) === $sender)>{{ $sender }}</option>
                @endforeach
            </select>
            <label for="reply_to">Adresse de réponse (facultative)</label>
            <input id="reply_to" name="reply_to" type="email" maxlength="254" value="{{ $saved->reply_to ?? '' }}">
            <p>Le serveur vérifie le profil et l’expéditeur à l’enregistrement. Cette action ne déclenche aucun envoi.</p>
            <button type="submit">Vérifier et enregistrer</button>
        </form>
    @endif
</div>
@endsection
