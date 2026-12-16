@if($item->children !== [])
    <details class="nav-disclosure nav-subgroup" data-ui-menu="{{ $item->id }}" @if($item->containsRoute(request()->route()?->getName())) open @endif>
        @include('afree::layouts.nav-disclosure-summary', ['text' => $item->label, 'photo' => $item->icon ?? '', 'photoModuleId' => $item->moduleId])
        <div class="nav-disclosure-links">
@endif
@if($item->route !== null)
    <a class="nav-link" href="{{ $item->url() }}" @if($item->children === [])data-ui-menu="{{ $item->id }}"@endif
        @if(request()->routeIs($item->route))aria-current="page"@endif>
        @include('afree::modules.photo-icon', ['name' => $item->icon ?? '', 'moduleId' => $item->moduleId, 'size' => 24])
        {{ $item->label }}
    </a>
@endif
@foreach($item->children as $child)
    @include('afree::layouts.ui-menu-item', ['item' => $child])
@endforeach
@if($item->children !== [])
        </div>
    </details>
@endif
