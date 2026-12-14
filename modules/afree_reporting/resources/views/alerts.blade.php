@extends('afree::layouts.app')
@section('page_title', 'Alertes de pilotage | Afree-ERP')

@section('content')
    <section>
        <h1>Alertes de pilotage</h1>
        <ul>
            @forelse ($alerts as $alert)
                <li>{{ $alert->message }}</li>
            @empty
                <li>Aucune alerte active enregistrée.</li>
            @endforelse
        </ul>
        <p>La liste présente les alertes reçues ; elle ne confirme pas à elle seule que tous les stocks sont suffisants.</p>
    </section>
@endsection
