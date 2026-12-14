@php($pad = $depth > 0 ? 'padding-left:'.(0.55 + ($depth * 0.75)).'rem!important;' : '')
@if($item->route !== null)
<a class="nav-link" href="{{ $item->url() }}" data-ui-menu="{{ $item->id }}" @if($pad !== '')style="{{ $pad }}"@endif @if(request()->routeIs($item->route))aria-current="page"@endif>
@if($item->icon !== null)
@include('afree::modules.photo-icon', ['name' => $item->icon, 'moduleId' => $item->moduleId])
@else
<span class="nav-dot" aria-hidden="true">{{ $depth === 0 ? '•' : '·' }}</span>
@endif
{{ $item->label }}</a>
@elseif($item->children !== [])
<div class="nav-label" data-ui-menu="{{ $item->id }}" @if($pad !== '')style="{{ $pad }}"@endif>{{ $item->label }}</div>
@endif
@foreach($item->children as $child)
@include('afree::layouts.ui-menu-item', ['item' => $child, 'depth' => $depth + 1])
@endforeach
