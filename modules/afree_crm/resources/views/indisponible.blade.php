@extends('afree::layouts.app')
@section('page_title', 'CRM indisponible | Afree-ERP')
@section('content')
<section class="paper" aria-labelledby="crm-indisponible">
    <h1 id="crm-indisponible">{{ $title }}</h1>
    <p>{{ $detail }}</p>
    <a class="btn" href="{{ route('afree.home') }}">Retour à l’accueil</a>
</section>
@endsection
