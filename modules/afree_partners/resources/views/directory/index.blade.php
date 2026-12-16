{{-- Annuaire web partagé clients/fournisseurs : onglets, filtres GET, tableau de fiches et pagination. --}}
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
        @if($permissions[$role]['create'])<div class="pt-actions">
            @if($permissions['import'])<a class="btn secondary" href="{{ route($route.'import') }}">{{ $supplier ? 'Importer des fournisseurs CSV' : 'Importer des clients CSV' }}</a>@endif
            <a class="btn pt-primary" data-afree-action href="{{ route($route.'create') }}"><span aria-hidden="true">＋</span> Ajouter un {{ $singular }}</a>
        </div>@endif
    </header>
    <nav class="pt-tabs" aria-label="Registre des partenaires">
        @if($permissions['customer']['read'])<a @if(!$supplier) aria-current="page" @endif href="{{ route('partners.customers.index') }}">@includeIf('afree::modules.photo-icon',['name' => 'clients', 'size' => 31])<span>Clients</span></a>@endif
        @if($permissions['supplier']['read'])<a @if($supplier) aria-current="page" @endif href="{{ route('partners.suppliers.index') }}">@includeIf('afree::modules.photo-icon',['name' => 'fournisseurs', 'size' => 31])<span>Fournisseurs</span></a>@endif
    </nav>
    @if(session('module_status'))<p class="pt-notice" role="status">{{ session('module_status') }}</p>@endif
    {{-- Le formulaire GET conserve les filtres dans l'URL pour pouvoir partager ou recharger la recherche. --}}
    <div class="pt-panel">
        <form class="pt-filters" data-afree-focus action="{{ route($route.'index') }}" method="get" aria-label="Filtres de la liste {{ $title }}">
            <div><label for="pt-q">Rechercher un {{ $singular }}</label><input type="search" id="pt-q" name="q" value="{{ $q }}" maxlength="120" placeholder="Nom, référence, e-mail, téléphone ou NIU" autocomplete="off"></div>
            <div><label for="pt-state">État</label><select id="pt-state" name="state">
                <option value="active" @selected($state === 'active')>Actifs</option><option value="archived" @selected($state === 'archived')>Archivés</option><option value="all" @selected($state === 'all')>Tous</option>
            </select></div>
            @if($categories->isNotEmpty())<div><label for="pt-category">Catégorie</label><select id="pt-category" name="category_id">
                <option value="">Toutes les catégories</option>@foreach($categories as $category)<option value="{{ $category->id }}" @selected($categoryId === $category->id)>{{ $category->name }}</option>@endforeach
            </select></div>@endif
            <div><label for="pt-sort">Trier par</label><select id="pt-sort" name="sort">
                <option value="name" @selected($sort === 'name')>Nom</option><option value="reference" @selected($sort === 'reference')>Référence</option>
                <option value="status" @selected($sort === 'status')>État</option><option value="created_at" @selected($sort === 'created_at')>Date de création</option>
            </select></div>
            <div><label for="pt-direction">Ordre</label><select id="pt-direction" name="direction">
                <option value="asc" @selected($direction === 'asc')>Croissant</option><option value="desc" @selected($direction === 'desc')>Décroissant</option>
            </select></div>
            <div><label for="pt-per-page">Fiches par page</label><select id="pt-per-page" name="per_page">
                @foreach([15, 30, 50, 100] as $limit)<option value="{{ $limit }}" @selected((int) $perPage === $limit)>{{ $limit }}</option>@endforeach
            </select></div>
            <button type="submit" class="pt-search-action" data-afree-action>Rechercher</button>
            @if($q !== '' || $state !== 'active' || $categoryId !== '' || $sort !== 'name' || $direction !== 'asc' || (int) $perPage !== 15)<a class="btn secondary" href="{{ route($route.'index') }}">Réinitialiser</a>@endif
        </form>
        <a class="btn secondary pt-export" aria-label="Exporter la liste filtrée des {{ $title }} au format CSV" href="{{ route($route.'export', request()->only(['q', 'state', 'status', 'category_id', 'sort', 'direction'])) }}">Exporter en CSV</a>
        @if($partners->isNotEmpty())
            <p class="pt-count" aria-live="polite" role="status">{{ $partners->total() }} {{ $partners->total() === 1 ? 'fiche' : 'fiches' }}</p>
            <div class="pt-table"><table><caption class="pt-sr">Liste paginée des {{ $title }}</caption><thead><tr><th scope="col">Nom et référence</th><th scope="col">Coordonnées</th><th scope="col">État</th><th scope="col"><span class="pt-sr">Action</span></th></tr></thead>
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
            <div class="pt-empty" role="status" aria-live="polite">
                <strong>{{ $q !== '' ? 'Aucun résultat pour cette recherche' : ($state === 'archived' ? 'Aucune fiche archivée' : 'Aucun '.$singular.($state === 'active' ? ' actif' : '').' pour le moment') }}</strong>
                <p>{{ $q !== '' || $state === 'archived' ? 'Essayez un autre nom, une référence ou un autre état.' : 'Ajoutez une fiche pour la retrouver ici.' }}</p>
                @if($q === '' && $state !== 'archived' && $permissions[$role]['create'])<a class="btn" href="{{ route($route.'create') }}">Ajouter un {{ $singular }}</a>@endif
            </div>
        @endif
    </div>
</div>
@endsection
