@extends('afree::layouts.app')
@section('page_title','Rôles des utilisateurs | Afree-ERP')
@section('content')
<div class="breadcrumb"><a href="{{ route('afree.profile.settings') }}">Paramètres</a> / Administration</div>
<div class="pagehead"><div><div class="eyebrow">Organisation active</div>
<h1>Rôles des utilisateurs</h1><p>Attribuez un rôle aux comptes de cette organisation, sans modifier les dossiers RH.</p></div></div>
<div class="paper" style="max-width:48rem">
@if($errors->any())<div class="error" role="alert"><ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
<p>Un administrateur peut inviter d’autres utilisateurs et modifier leurs rôles. Les nouveaux comptes commencent comme membres.</p>
@foreach($accounts as $account)
@php($labels=$ctx->roleLabels((int)$account->user_id,$org))
<section class="sample">
<h2>{{ $account->name }}</h2>
<p>{{ $account->username }} · {{ $labels ? implode(', ',$labels) : 'Aucun rôle' }}</p>
@if((int)$account->user_id===(int)auth()->id())
<p>Votre compte. Votre propre rôle ne peut pas être modifié ici.</p>
@else
<form method="post" action="{{ route('afree.admin.roles.save',$account->membership_id) }}">
@csrf
<label for="role-{{ $account->membership_id }}">Rôle d’accès</label>
<select id="role-{{ $account->membership_id }}" name="role">
<option value="member" @selected(!in_array('Administrateur',$labels,true))>Membre</option>
<option value="admin" @selected(in_array('Administrateur',$labels,true))>Administrateur</option></select>
<div class="buttons"><button type="submit">Enregistrer le rôle</button></div>
</form>
@endif
</section>
@endforeach
<div class="buttons">
@if($accounts->previousPageUrl())<a href="{{ $accounts->previousPageUrl() }}">Précédent</a>@endif
@if($accounts->nextPageUrl())<a href="{{ $accounts->nextPageUrl() }}">Suivant</a>@endif
</div></div>
@endsection