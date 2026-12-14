@extends('afree::layouts.app')
@section('page_title', 'Programmer une relance e-mail | Afree-ERP')
@section('content')
<div class="breadcrumb"><a href="{{ route('crm.leads.index') }}">Prospects</a> / <a href="{{ route('crm.leads.show', $lead->id) }}">{{ $lead->name }}</a> / Relance e-mail</div>
<h1>Programmer une relance e-mail</h1>

@if($errors->any())
    <div class="error" role="alert">
        <ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
@endif

@if($lead->email_followup_opted_out)
    <p class="alert">Ce prospect s’oppose aux relances e-mail.</p>
@elseif($lead->status === 'disqualified')
    <p class="alert">Ce prospect est disqualifié. Vous ne pouvez pas programmer de relance.</p>
@elseif(! $lead->email)
    <p class="alert">Ce prospect n’a pas encore d’adresse e-mail validée. Complétez sa fiche avant de programmer une relance.</p>
@else
    <div class="paper">
        <p><strong>Adresse du destinataire :</strong> {{ $lead->email }}</p>
        <form method="post" action="{{ route('crm.followups.store', $lead->id) }}">
            @csrf
            <input type="hidden" name="send_key" value="{{ is_string(old('send_key')) && ! $errors->has('send_key') ? old('send_key') : $sendKey }}">
            <label for="scheduled_at">Date et heure d’envoi</label>
            <input id="scheduled_at" type="datetime-local" name="scheduled_at" value="{{ old('scheduled_at', $defaultScheduledAt) }}" required>

            <label for="subject">Objet</label>
            <input id="subject" type="text" name="subject" maxlength="190" value="{{ old('subject') }}" required>

            <label for="body">Message</label>
            <textarea id="body" name="body" rows="6" style="width:100%" required>{{ old('body') }}</textarea>

            <label class="checkline">
                <input type="checkbox" name="confirmed" value="1" @checked(old('confirmed')) required>
                Je confirme que ce prospect peut être contacté par e-mail et que cette relance est appropriée.
            </label>

            <div class="buttons">
                <button type="submit">Confirmer la programmation</button>
                <a class="btn secondary" href="{{ route('crm.leads.show', $lead->id) }}">Annuler</a>
            </div>
        </form>
    </div>
@endif
@endsection
