@extends('afree::layouts.app')
@section('content')
@php($labels = ['draft'=>'Brouillon','sent'=>'Envoyé','accepted'=>'Accepté','rejected'=>'Refusé','expired'=>'Expiré'])
<div class="container py-4">
    <h1>Devis</h1>
    @if($canCreate)<a class="btn btn-primary" href="{{ route('sales.quotes.create') }}">Nouveau devis</a>@endif
    <table class="table mt-3">
        <thead><tr><th scope="col">Devis</th><th scope="col">Client</th><th scope="col">Statut</th><th scope="col">Total TTC</th></tr></thead>
        <tbody>
        @forelse($quotes as $quote)
            <tr><td><a href="{{ route('sales.quotes.show', $quote->id) }}">{{ $quote->number }}</a></td><td>{{ $quote->customer_name }}</td><td>{{ $labels[$quote->effectiveStatus] }}</td><td>{{ $quote->total }} {{ $quote->currency }}</td></tr>
        @empty
            <tr><td colspan="4">Aucun devis enregistré.</td></tr>
        @endforelse
        </tbody>
    </table>
    {{ $quotes->links() }}
</div>
@endsection
