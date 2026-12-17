@extends('afree::layouts.app')
@section('page_title','Paramètres du profil | Afree-ERP')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Compte personnel</div>
<h1>Paramètres du profil</h1><p>Gérez votre photo, vos coordonnées et vos notifications.</p></div></div>
<div class="paper" style="max-width:46rem">
<div class="sample"><strong>{{ $profile->name }}</strong>
<p>Rôle dans cette organisation : {{ $roles ? implode(', ',$roles) : 'Aucun rôle attribué' }}.</p></div>
@if($errors->any())<div class="error" role="alert"><ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

<h2 class="section-title">Photo de profil</h2>
@if($hasPhoto)
<img src="{{ route('afree.profile.photo') }}" alt="Votre photo de profil" width="80" height="80" style="object-fit:cover;border-radius:50%">
@else
<p>Vos initiales s’affichent tant que vous n’ajoutez pas de photo.</p>
@endif
<form method="post" action="{{ route('afree.profile.photo.store') }}" enctype="multipart/form-data">
@csrf
<label for="profile-photo">Choisir une image JPG, PNG ou WebP (2 Mo maximum)</label>
<input required id="profile-photo" name="photo" type="file" accept="image/jpeg,image/png,image/webp">
<div class="buttons"><button type="submit">{{ $hasPhoto ? 'Remplacer la photo' : 'Ajouter la photo' }}</button></div>
</form>
@if($hasPhoto)
<form method="post" action="{{ route('afree.profile.photo.remove') }}" style="margin-top: 0.75rem;">@csrf @method('DELETE')
<div class="buttons"><button type="submit">Retirer la photo</button></div></form>
@endif

<h2 class="section-title">Coordonnées</h2>
<p><strong>Adresse e-mail :</strong> {{ $profile->email ?: 'Non renseignée' }}.
<a class="quiet-link" href="{{ route('afree.profile.email') }}">{{ $profile->email ? 'Modifier l’adresse e-mail' : 'Ajouter une adresse e-mail' }}</a></p>
<form method="post" action="{{ route('afree.profile.save') }}">
@csrf
<label for="profile-phone">Téléphone</label>
<input type="tel" id="profile-phone" name="contact_phone" maxlength="30" autocomplete="tel" placeholder="+237 …" value="{{ old('contact_phone',$profile->contact_phone) }}">
<p>Avec l’indicatif du pays. Enregistrer ce numéro ne connecte pas Telegram.</p>
<h2 class="section-title">Notifications</h2>
<input type="hidden" name="email_notifications" value="0">
<label class="checkline"><input type="checkbox" name="email_notifications" value="1" @checked(old('email_notifications',$profile->email_notifications))>J’accepte de recevoir les notifications d’Afree-ERP par e-mail.</label>
<p>Cette préférence est enregistrée. L’envoi d’e-mails n’est pas encore configuré.</p>
<div class="buttons"><button type="submit">Enregistrer les paramètres</button></div>
</form>
@if($extensions !== [])
<h2 class="section-title">Services liés à votre compte</h2>
<nav class="buttons" aria-label="Services liés à votre compte" data-ui-slot="account.profile.actions">
@foreach($extensions as $extension)
<a class="btn secondary" href="{{ $extension->url() }}">{{ $extension->label }}</a>
@endforeach
</nav>
@endif
@if(app(\Afree\Base\Tenancy\OrganizationContext::class)->hasRole((int)auth()->id(),request()->attributes->get('organization_id'),'admin'))
<h2 class="section-title">Administration de l’organisation</h2>
<div class="buttons">
<a class="btn secondary" href="{{ route('afree.admin.channels') }}">E-mail et Telegram</a>
<a class="btn secondary" href="{{ route('afree.admin.roles') }}">Rôles des utilisateurs</a>
@if(app(\Afree\Base\Identity\ResetLocalRecipe::class)->allowed(request()))
<a class="btn secondary" href="{{ route('afree.local-recipe.confirm') }}">Réinitialiser l’application</a>
@endif
</div>
@endif
</div>
@endsection