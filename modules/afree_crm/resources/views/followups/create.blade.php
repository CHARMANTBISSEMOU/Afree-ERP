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

@if(! $lead->email)
    <p class="alert">Ce prospect n’a pas encore d’adresse e-mail validée. Complétez sa fiche avant de programmer une relance.</p>
@else
    <div class="paper">
        <p><strong>Destinataire approuvé :</strong> {{ $lead->email }}</p>
        <form method="post" action="{{ route('crm.followups.store', $lead->id) }}">
            @csrf
            <label for="scheduled_at">Date et heure d’envoi</label>
            <input id="scheduled_at" type="datetime-local" name="scheduled_at" value="{{ old('scheduled_at', $defaultScheduledAt) }}" required>

            <label for="subject">Objet</label>
            <input id="subject" type="text" name="subject" maxlength="190" value="{{ old('subject') }}" required>

            <label for="body">Message</label>
            <textarea id="body" name="body" rows="6" style="width:100%" required>{{ old('body') }}</textarea>

            <label class="checkline">
                <input type="checkbox" name="confirmed" value="1" @checked(old('confirmed')) required>
                Je confirme la programmation de cet e-mail (aucun envoi avant l’échéance).
            </label>

            <div class="buttons">
                <button type="submit">Confirmer la programmation</button>
                <a class="btn secondary" href="{{ route('crm.leads.show', $lead->id) }}">Annuler</a>
            </div>
        </form>
    </div>
@endif
@endsection
