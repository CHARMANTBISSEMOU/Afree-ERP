@extends('afree::layouts.app')
@section('page_title', 'Catalogue | Afree-ERP')
@section('content')
<style>
.catalog-workspace { --catalog-border: #d6e1e9; --catalog-tint: #f4f8fb; --catalog-ink: #163852; }
.catalog-nav { display:flex; flex-wrap:wrap; gap:.35rem; margin:.75rem 0 1.25rem; border-bottom:1px solid var(--catalog-border); }
.catalog-nav a { padding:.65rem .85rem; color:var(--catalog-ink); text-decoration:none; border-radius:.45rem .45rem 0 0; }
.catalog-nav a[aria-current="page"] { background:var(--catalog-tint); box-shadow:inset 0 -2px var(--accent); font-weight:750; }
.catalog-workspace .paper { margin:0 0 1rem; }
.catalog-workspace .muted { display:block; }
.catalog-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(min(100%,14rem),1fr)); gap:.8rem 1rem; }
.catalog-grid label { margin-top:0; }
.catalog-actions { display:flex; align-items:center; flex-wrap:wrap; gap:.6rem; margin-top:1rem; }
.catalog-field-row { display:flex; align-items:flex-end; gap:.5rem; }
.catalog-field-row > label { flex:1; min-width:0; }
.catalog-barcode-field { min-width:0; }
.catalog-barcode-field [data-invoice-scan] { margin-top:.6rem; }
.catalog-barcode-field [data-invoice-scan-start] { max-width:100%; white-space:normal; text-align:left; }
.catalog-workspace textarea { display:block; width:100%; min-height:5rem; font:inherit; border:1px solid #90a4b9; border-radius:.42rem; padding:.6rem; }
.catalog-notice { padding:.7rem .9rem; margin:.6rem 0; border-radius:.45rem; background:#e9f5ec; color:#214d31; }
.catalog-help { display:block; margin:.35rem 0; color:var(--muted); font-size:.9rem; font-weight:400; }
.catalog-dialog { width:min(92vw,30rem); max-height:85vh; overflow:auto; border:1px solid var(--catalog-border); border-radius:.85rem; padding:1.2rem; }
.catalog-dialog::backdrop { background:#12233699; }
.catalog-dialog[open] { animation:catalog-enter 140ms ease-out; }
.catalog-dialog video { display:block; width:100%; max-height:45vh; background:#142739; border-radius:.5rem; }
.catalog-dialog video[hidden] { display:none; }
.catalog-workspace details { margin:.75rem 0; }
.catalog-workspace summary { cursor:pointer; width:fit-content; font-weight:650; }
.catalog-workspace :focus-visible { outline:2px solid #1d5c89; outline-offset:3px; }
.catalog-picture{display:block;max-width:min(100%,17rem);max-height:13rem;object-fit:contain;margin:.4rem 0 .9rem;border-radius:.7rem;background:var(--catalog-tint)}
.catalog-picture-field{border:1px solid var(--catalog-border);border-radius:.6rem;padding:.75rem;margin:1rem 0 0}
.catalog-picture-field input[type=checkbox]{width:auto;display:inline;margin-right:.4rem}
.catalog-workspace .document-list{overflow-x:auto}
.catalog-empty { text-align:center; padding:1rem; }
.catalog-facts { display:grid; grid-template-columns:repeat(auto-fit,minmax(min(100%,11rem),1fr)); gap:.85rem; margin:0; }
.catalog-facts div { padding:.65rem; background:var(--catalog-tint); border-radius:.45rem; overflow-wrap:anywhere; }
.catalog-facts dt { color:var(--muted); font-size:.9rem; }
.catalog-facts dd { margin:.15rem 0 0; font-weight:650; }
@keyframes catalog-enter { from { transform:translateY(.3rem); opacity:.6; } to { transform:translateY(0); opacity:1; } }
@media (prefers-reduced-motion: reduce) { .catalog-dialog[open] { animation:none; } }
</style>
<section class="catalog-workspace" aria-label="Catalogue">
<div class="breadcrumb"><a href="{{ route('afree.home') }}">Accueil</a> / Catalogue</div>
<nav class="catalog-nav" aria-label="Catalogue">
<a href="{{ route('catalog.products.index') }}" @if(request()->routeIs('catalog.products.*')) aria-current="page" @endif>@include('afree::modules.photo-icon',['name' => 'produits', 'size' => 28])<span>Produits</span></a>
<a href="{{ route('catalog.services.index') }}" @if(request()->routeIs('catalog.services.*')) aria-current="page" @endif>@include('afree::modules.photo-icon',['name' => 'services', 'size' => 28])<span>Services</span></a>
@if($can('price.update'))
<a href="{{ route('catalog.special-prices.index') }}" @if(request()->routeIs('catalog.special-prices.*')) aria-current="page" @endif>@include('afree::modules.photo-icon',['name' => 'tarifs-speciaux', 'size' => 28])<span>Tarifs spéciaux</span></a>
@endif
@if($can('category.manage') || $can('unit.manage') || $can('taxrate.manage'))
<a href="{{ route('catalog.settings.index') }}" @if(request()->routeIs('catalog.settings.*')) aria-current="page" @endif>@include('afree::modules.photo-icon',['name' => 'parametres', 'size' => 28])<span>Paramètres</span></a>
@endif
</nav>
@if(session('catalog_notice'))<p class="catalog-notice" role="status">{{ session('catalog_notice') }}</p>@endif
@if($errors->any())
<div class="error" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif
@yield('catalog')
</section>
@endsection
