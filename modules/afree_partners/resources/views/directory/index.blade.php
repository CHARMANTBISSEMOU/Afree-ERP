@extends('afree::layouts.app')
@php
    $supplier = $role === 'supplier';
    $title = $supplier ? 'Fournisseurs' : 'Clients';
    $singular = $supplier ? 'fournisseur' : 'client';
    $route = $supplier ? 'partners.suppliers.' : 'partners.customers.';
@endphp
@section('page_title', $title.' | Afree-ERP')
@section('content')
@include('partners::directory.styles')
@include('partners::directory.visual')
<div class="pt-workspace {{ $supplier ? 'pt-supplier-view' : '' }}">
    <div class="breadcrumb"><a href="{{ route('afree.home') }}">Accueil</a> / Partenaires / {{ $title }}</div>
    <header data-afree-intro class="pt-hero {{ $supplier ? 'pt-supplier' : '' }}">
        <div><span class="pt-kicker">{{ $supplier ? 'Achats et approvisionnement' : 'Relations clients' }}</span>
            <h1>{{ $title }}</h1>
            <p>{{ $supplier ? 'Retrouvez les entreprises et personnes auprès desquelles vous achetez.' : 'Retrouvez les entreprises et personnes à qui vous vendez.' }}</p></div>
        @if($permissions[$role]['create'])<a class="btn pt-primary" data-afree-action href="{{ route($route.'create') }}"><span aria-hidden="true">＋</span> Ajouter un {{ $singular }}</a>@endif
    </header>
    <nav class="pt-tabs" aria-label="Registre des partenaires">
        @if($permissions['customer']['read'])<a @if(!$supplier) aria-current="page" @endif href="{{ route('partners.customers.index') }}">@includeIf('afree::modules.photo-icon',['name' => 'clients', 'size' => 31])<span>Clients</span></a>@endif
        @if($permissions['supplier']['read'])<a @if($supplier) aria-current="page" @endif href="{{ route('partners.suppliers.index') }}">@includeIf('afree::modules.photo-icon',['name' => 'fournisseurs', 'size' => 31])<span>Fournisseurs</span></a>@endif
    </nav>
    @if(session('module_status'))<p class="pt-notice" role="status">{{ session('module_status') }}</p>@endif
    <div class="pt-panel">
        <form class="pt-filters" data-afree-focus action="{{ route($route.'index') }}" method="get">
            <div><label for="pt-q">Rechercher un {{ $singular }}</label><input type="search" id="pt-q" name="q" value="{{ $q }}" maxlength="120" placeholder="Nom, référence, e-mail ou NIU"></div>
            <div><label for="pt-state">État</label><select id="pt-state" name="state">
                <option value="active" @selected($state === 'active')>Actifs</option><option value="archived" @selected($state === 'archived')>Archivés</option><option value="all" @selected($state === 'all')>Tous</option>
            </select></div>
            <button type="submit" class="pt-search-action" data-afree-action>Rechercher</button>
            @if($q !== '' || $state !== 'active')<a class="btn secondary" href="{{ route($route.'index') }}">Réinitialiser</a>@endif
        </form>
        @if($partners->isNotEmpty())
            <p class="pt-count">{{ $partners->total() }} {{ $partners->total() === 1 ? 'fiche' : 'fiches' }}</p>
            <div class="pt-table"><table><thead><tr><th scope="col">Nom et référence</th><th scope="col">Coordonnées</th><th scope="col">État</th><th scope="col"><span class="pt-sr">Action</span></th></tr></thead>
            <tbody>@foreach($partners as $partner)
                <tr><td><a class="pt-name" href="{{ route('partners.show', $partner->id) }}">{{ $partner->name }}</a><small>{{ $partner->reference }} · {{ __('partners::partners.kind.'.$partner->kind->value) }}</small></td>
                <td>{{ $partner->email ?? $partner->phone ?? 'Non renseignées' }} @if($partner->email && $partner->phone)<small>{{ $partner->phone }}</small>@endif</td>
                <td><span class="pt-pill {{ $partner->isArchived() ? 'pt-archived' : '' }}">{{ __('partners::partners.status.'.$partner->status->value) }}</span></td>
                <td><a class="pt-link-action" href="{{ route('partners.show', $partner->id) }}" aria-label="Ouvrir la fiche de {{ $partner->name }}">Ouvrir →</a></td></tr>
            @endforeach</tbody></table></div>
            @if($partners->hasPages())<nav class="pt-pagination" aria-label="Pagination">
                @if($partners->previousPageUrl())<a href="{{ $partners->previousPageUrl() }}">← Précédente</a>@endif
                <span>Page {{ $partners->currentPage() }} sur {{ $partners->lastPage() }}</span>
                @if($partners->nextPageUrl())<a href="{{ $partners->nextPageUrl() }}">Suivante →</a>@endif
            </nav>@endif
        @else
            <div class="pt-empty">
                <strong>{{ $q !== '' ? 'Aucun résultat pour cette recherche' : ($state === 'archived' ? 'Aucune fiche archivée' : 'Aucun '.$singular.($state === 'active' ? ' actif' : '').' pour le moment') }}</strong>
                <p>{{ $q !== '' || $state === 'archived' ? 'Essayez un autre nom, une référence ou un autre état.' : 'Ajoutez une fiche pour la retrouver ici.' }}</p>
                @if($q === '' && $state !== 'archived' && $permissions[$role]['create'])<a class="btn" href="{{ route($route.'create') }}">Ajouter un {{ $singular }}</a>@endif
            </div>
        @endif
    </div>
</div>
@endsection
