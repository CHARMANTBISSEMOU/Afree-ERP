@extends('afree::layouts.app')
@section('page_title', 'Stocks | Afree-ERP')
@section('content')
<style>
.inventory-workspace { --inventory-border: #d6e1e9; --inventory-tint: #f4f8fb; --inventory-ink: #163852; }
.inventory-nav { display:flex; flex-wrap:wrap; gap:.35rem; margin:.75rem 0 1.25rem; border-bottom:1px solid var(--inventory-border); }
.inventory-nav a { display:inline-flex; align-items:center; gap:.45rem; padding:.65rem .85rem; color:var(--inventory-ink); text-decoration:none; border-radius:.45rem .45rem 0 0; }
.inventory-nav a[aria-current="page"] { background:var(--inventory-tint); box-shadow:inset 0 -2px var(--accent); font-weight:750; }
.inventory-workspace .paper { margin:0 0 1rem; }
.inventory-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(min(100%,12rem),1fr)); gap:.8rem 1rem; align-items:end; }
.inventory-grid label { margin-top:0; }
.inventory-actions { display:flex; align-items:center; flex-wrap:wrap; gap:.6rem; margin-top:1rem; }
.inventory-alert-banner { padding:.7rem .9rem; margin:.6rem 0; border-radius:.45rem; background:#fdecea; color:#8e2820; font-weight:600; }
.inventory-notice { padding:.7rem .9rem; margin:.6rem 0; border-radius:.45rem; background:#e9f5ec; color:#214d31; }
.inventory-badge { display:inline-block; padding:.16rem .5rem; border-radius:999px; font-size:.8rem; font-weight:700; background:#edf3f9; color:#183954; }
.inventory-badge.low { background:#fdecea; color:#8e2820; }
.inventory-badge.ok { background:#e9f5ec; color:#214d31; }
.inventory-badge.muted { background:#eef1f4; color:#55677b; }
.inventory-facts { display:grid; grid-template-columns:repeat(auto-fit,minmax(min(100%,11rem),1fr)); gap:.85rem; margin:0; }
.inventory-facts div { padding:.65rem; background:var(--inventory-tint); border-radius:.45rem; overflow-wrap:anywhere; }
.inventory-facts dt { color:var(--muted); font-size:.9rem; }
.inventory-facts dd { margin:.15rem 0 0; font-weight:650; }
.inventory-empty { text-align:center; padding:1rem; }
.inventory-inline-form { display:inline; }
.inventory-checkline { display:flex; align-items:center; gap:.45rem; font-weight:600; margin-top:.6rem; }
.inventory-checkline input[type=checkbox] { width:auto; margin:0; }
.inventory-thumb { width:2.5rem; height:2.5rem; object-fit:cover; border-radius:.35rem; background:var(--inventory-tint); vertical-align:middle; }
.inventory-kpis { display:grid; grid-template-columns:repeat(auto-fit,minmax(min(100%,12rem),1fr)); gap:.85rem; margin:0 0 1rem; }
.inventory-kpis div { padding:.9rem; background:var(--inventory-tint); border-radius:.55rem; }
.inventory-kpis dt { color:var(--muted); font-size:.9rem; }
.inventory-kpis dd { margin:.2rem 0 0; font-size:1.45rem; font-weight:800; color:var(--inventory-ink); }
.inventory-bar { height:.5rem; background:#e6edf3; border-radius:999px; overflow:hidden; min-width:5rem; }
.inventory-bar span { display:block; height:100%; background:var(--accent); }
.inventory-workspace textarea { display:block; width:100%; min-height:4.5rem; font:inherit; border:1px solid #90a4b9; border-radius:.42rem; padding:.6rem; }
</style>
<section class="inventory-workspace" aria-label="Stocks">
<div class="breadcrumb"><a href="{{ route('afree.home') }}">Accueil</a> / Stocks</div>
<nav class="inventory-nav" aria-label="Stocks">
<a href="{{ route('inventory.dashboard') }}" @if(request()->routeIs('inventory.dashboard')) aria-current="page" @endif><span>Tableau de bord</span></a>
<a href="{{ route('inventory.stock.index') }}" @if(request()->routeIs('inventory.stock.*')) aria-current="page" @endif>@include('afree::modules.photo-icon', ['name' => 'disponibilites', 'size' => 28])<span>Stock disponible</span></a>
<a href="{{ route('inventory.alerts.index') }}" @if(request()->routeIs('inventory.alerts.*')) aria-current="page" @endif><span>Alertes</span>@if(($openAlertCount ?? 0) > 0) <span class="inventory-badge low" aria-label="{{ $openAlertCount }} alerte(s) non vue(s)">{{ $openAlertCount }}</span>@endif</a>
@if($canMoveStock ?? false)
<a href="{{ route('inventory.movements.receipt.create') }}" @if(request()->routeIs('inventory.movements.receipt.*')) aria-current="page" @endif>@include('afree::modules.photo-icon', ['name' => 'disponibilites', 'size' => 28])<span>Entrée</span></a>
<a href="{{ route('inventory.movements.issue.create') }}" @if(request()->routeIs('inventory.movements.issue.*')) aria-current="page" @endif><span>Sortie</span></a>
<a href="{{ route('inventory.movements.transfer.create') }}" @if(request()->routeIs('inventory.movements.transfer.*')) aria-current="page" @endif><span>Transfert</span></a>
@endif
<a href="{{ route('inventory.movements.index') }}" @if(request()->routeIs('inventory.movements.index')) aria-current="page" @endif><span>Historique</span></a>
@if($canManageReservations ?? false)
<a href="{{ route('inventory.reservations.index') }}" @if(request()->routeIs('inventory.reservations.*')) aria-current="page" @endif><span>{{ __('inventory::inventory.nav.reservations') }}</span></a>
@endif
<a href="{{ route('inventory.adjustments.index') }}" @if(request()->routeIs('inventory.adjustments.*')) aria-current="page" @endif>@include('afree::modules.photo-icon', ['name' => 'disponibilites', 'size' => 28])<span>Inventaires</span></a>
<a href="{{ route('inventory.warehouses.index') }}" @if(request()->routeIs('inventory.warehouses.*')) aria-current="page" @endif>@include('afree::modules.photo-icon', ['name' => 'organisation', 'size' => 28])<span>Entrepôts</span></a>
</nav>
@if(($openAlertCount ?? 0) > 0 && !request()->routeIs('inventory.alerts.*'))
<p class="inventory-alert-banner" role="status">⚠ {{ $openAlertCount }} nouvelle(s) alerte(s) de stock : des articles sont passés sous leur seuil. <a href="{{ route('inventory.alerts.index') }}">Voir les alertes</a></p>
@endif
@if(session('inventory_notice'))<p class="inventory-notice" role="status">{{ session('inventory_notice') }}</p>@endif
@if($errors->any())
<div class="error" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif
@yield('inventory')
</section>
@endsection
