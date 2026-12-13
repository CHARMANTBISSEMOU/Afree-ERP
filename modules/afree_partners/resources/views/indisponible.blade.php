@extends('afree::layouts.app')
@section('page_title','Partenaires | Mise à jour nécessaire')
@section('content')
<section class="paper" aria-labelledby="partners-indisponible">
    <h1 id="partners-indisponible">{{ $title }}</h1>
    <p>{{ $detail }}</p>
    <a class="btn" href="{{ route('afree.home') }}">Retour à l’accueil</a>
</section>
@endsection
