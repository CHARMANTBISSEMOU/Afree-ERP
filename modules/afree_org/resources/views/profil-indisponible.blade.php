@extends('afree::layouts.app')
@section('page_title', 'Organisation indisponible | Afree-ERP')
@section('content')
<section class="paper" aria-labelledby="organisation-indisponible">
    <h1 id="organisation-indisponible">{{ $title }}</h1>
    <p>{{ $detail }}</p>
    <a class="btn" href="{{ route('afree.home') }}">Retour à l’accueil</a>
</section>
@endsection
