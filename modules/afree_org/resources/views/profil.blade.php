@extends('afree::layouts.app')
@section('page_title','Organisation · Afree-ERP')
@section('content')
<link rel="stylesheet" href="{{ asset('css/organisation-profil.css') }}">
@php
    $fields = [
        'raison_sociale'=>['Raison sociale','text','Nom officiel de l’entreprise',150,true],
        'numero_identification'=>['Numéro fiscal ou d’identification','text','NIU ou équivalent',50,false],
        'courriel'=>['Adresse e-mail professionnelle','email','contact@exemple.com',255,false],
        'telephone'=>['Téléphone professionnel','tel','+237 6…',35,false],
        'pays'=>['Pays','text','Ex. Cameroun',100,false],
        'ville'=>['Ville','text','Ex. Yaoundé',100,false],
        'adresse'=>['Adresse du siège','text','Rue, quartier, boîte postale…',255,false],
    ];
    $countries = ['Cameroun','Gabon','Congo','République démocratique du Congo','Tchad','République centrafricaine','Guinée équatoriale','Bénin','Burkina Faso','Côte d’Ivoire','Guinée','Mali','Niger','Sénégal','Togo','Maroc','Tunisie','Nigeria','Ghana','Rwanda','Madagascar','Afrique du Sud','France','Belgique','Suisse','Canada'];
@endphp
<div class="org-profile">
    <header class="org-hero">
        @if($profil?->fichier_logo_id)
            <img class="org-avatar" src="{{ route('organisation.profil.logo') }}" alt="Logo de l’organisation">
        @else
            <div class="org-avatar org-monogram" aria-hidden="true">OR</div>
        @endif
        <div><p class="org-kicker">ESPACE DE TRAVAIL</p><h1>{{ $profil?->raison_sociale ?? 'Organisation' }}</h1>
        </div>
        <div class="org-key"><small>Identifiant de l’espace</small><strong>{{ $workspaceKey }}</strong></div>
    </header>

    @if($canInvite || $outils)
        <nav class="org-tools" aria-label="Actions liées à l’organisation" data-ui-slot="organization.profile.tabs">
            @if($canInvite)<a class="btn secondary" href="{{ route('afree.invite.index') }}">Inviter un utilisateur</a>@endif
            @foreach($outils as $outil)<a class="btn secondary" href="{{ $outil['url'] }}" @if(!empty($outil['id']))data-ui-ext="{{ $outil['id'] }}"@endif>{{ $outil['label'] }}</a>@endforeach
        </nav>
    @endif
    @if($canEdit)
    <form method="post" action="{{ route('organisation.profil.modifier') }}" enctype="multipart/form-data" data-org-profile>
        @csrf
        @method('PUT')
        @if($errors->any())
            <div role="alert" class="org-error"><strong>Vérifiez les informations suivantes :</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
        @endif
    @else
        <div data-org-profile>
        <p class="org-note">Consultation uniquement. Un administrateur peut modifier cette fiche.</p>
    @endif

    <div class="org-grid">
        <section class="org-card" aria-labelledby="org-identity">
            <header><h2 id="org-identity">Identité et contact</h2></header>
            @foreach(['raison_sociale','numero_identification','courriel','telephone'] as $name)
                @include('org::champ', ['field'=>$fields[$name],'name'=>$name])
            @endforeach
            @if($canEdit)
                <label for="org-devise">Devise de référence</label>
                <select id="org-devise" name="devise" required>
                    @foreach($currencies as $code=>$label)
                        <option value="{{ $code }}" @selected(old('devise', $profil?->devise ?? 'XAF')===$code)>{{ $code }} · {{ $label }}</option>
                    @endforeach
                </select>
                <label for="org-logo">Logo de l’organisation</label>
                <input type="file" name="logo" id="org-logo" accept="image/jpeg,image/png" aria-describedby="org-logo-help">
                <small id="org-logo-help">JPG ou PNG, 2 Mo maximum.</small>
                @if($profil?->fichier_logo_id)<label class="org-remove"><input type="checkbox" name="retirer_logo" value="1"> Retirer le logo actuel</label>@endif
            @else
                <dl><dt>Devise de référence</dt><dd>{{ $profil?->devise ?? 'XAF' }}</dd></dl>
            @endif
        </section>
        <section class="org-card" aria-labelledby="org-location">
            <header><h2 id="org-location">Adresse et localisation</h2></header>
            @foreach(['pays','ville','adresse'] as $name)
                @include('org::champ', ['field'=>$fields[$name],'name'=>$name])
            @endforeach
            @if($canEdit)
                <datalist id="org-pays-list">@foreach($countries as $country)<option value="{{ $country }}"></option>@endforeach</datalist>
                <datalist id="org-ville-list">
                    @if(old('pays',$profil?->pays) === 'Cameroun')
                        @foreach(['Yaoundé','Douala','Bafoussam','Bamenda','Garoua','Ngaoundéré','Bertoua','Maroua','Ebolowa','Kribi','Buea','Limbe','Bafia','Ndikiniméki'] as $city)<option value="{{ $city }}"></option>@endforeach
                    @endif
                </datalist>
                <small>Choisissez une suggestion ou saisissez un autre pays ou une autre ville.</small>
                <details class="org-coordinates" @if($errors->has('latitude') || $errors->has('longitude')) open @endif>
                    <summary>Placer le repère avec les coordonnées GPS</summary>
                    <p>Collez la latitude et la longitude de votre adresse si vous les connaissez.</p>
                    <div class="org-coordinate-fields">
                    @foreach(['latitude'=>90,'longitude'=>180] as $name=>$limit)
                        <div><label for="org-{{ $name }}">{{ ucfirst($name) }}</label>
                        <input id="org-{{ $name }}" type="number" name="{{ $name }}" inputmode="decimal" min="{{ -$limit }}" max="{{ $limit }}" step="any" value="{{ old($name,$profil?->{$name}) }}"></div>
                    @endforeach
                    </div>
                </details>
            @endif

            <div class="org-map"
                @if($canEdit) data-lookup="{{ route('organisation.profil.adresse') }}" @endif
                data-lat="{{ $profil?->latitude }}" data-lon="{{ $profil?->longitude }}"
                data-city="{{ $profil?->ville }}" data-country="{{ $profil?->pays }}"
                data-leaflet-js="{{ asset('vendor/leaflet/leaflet.js') }}"
                data-leaflet-css="{{ asset('vendor/leaflet/leaflet.css') }}"
                data-outline="{{ asset('geo/pays-natural-earth.geojson') }}">
                <div class="org-map-actions">
                    <button class="secondary" type="button" data-map-open hidden>Choisir sur la carte</button>
                    @if($canEdit)
                        <button class="secondary" type="button" data-map-gps aria-label="Utiliser ma position pour rechercher l’adresse avec Photon" hidden>Utiliser ma position</button>
                        <button class="secondary" type="button" data-map-center hidden>Utiliser le centre de la carte</button>
                    @endif
                </div>
                <div data-map-canvas class="org-map-canvas" aria-label="Carte de localisation de l’organisation" hidden></div>
                <p data-map-status role="status" hidden></p>
            </div>
        </section>
    </div>

    @if($canEdit)
        <footer class="org-save"><button type="submit">Enregistrer la fiche</button></footer>
    </form>
    @else
    </div>
    @endif
</div>
<script src="{{ asset('js/organisation-profil.js') }}?v=2" defer></script>
@endsection
