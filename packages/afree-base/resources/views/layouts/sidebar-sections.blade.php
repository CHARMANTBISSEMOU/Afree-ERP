@php
    $sidebarSections = \Afree\Base\Modules\WorkspaceNavigation::SECTIONS;
    $sectionPhotos = \Afree\Base\Modules\WorkspaceNavigation::SECTION_PHOTOS;
    $moduleSections = \Afree\Base\Modules\WorkspaceNavigation::MODULE_SECTIONS;
    $subgroupLabels = \Afree\Base\Modules\WorkspaceNavigation::MENU_SUBGROUPS;
    $uiRegistry = app(\Afree\Base\Ui\UiExtensionRegistry::class);
    $menuModuleIds = ['afree_stock' => 'afree_inventory', 'afree_purchases' => 'afree_purchase'];
    $canUseWorkspaceTab = fn ($module, $tab) => ! $uiRegistry->hasDeclaredMenus($menuModuleIds[$module] ?? $module)
        && ($module !== 'afree_catalog' || !\Illuminate\Support\Facades\Route::has('catalog.products.index')
            || $lifecycle->permitted($uid, $org, 'catalog.product.read'));
    $workspaceGroups = $nav->visibleGroups($allowed, $canUseWorkspaceTab);
    $uiMenuGroups = collect($uiRegistry->menusFor($uid, $org, $lifecycle->activeModuleIds($org)))
        ->groupBy(fn ($menu) => $menu->section ?? $moduleSections[$menu->moduleId] ?? '');
    $currentRoute = request()->route()?->getName();
    $currentModule = request()->route('module');
    $currentTab = request()->route('tab');
    $containsRoute = fn ($menu) => $menu->containsRoute($currentRoute);
    $activeModuleGroup = [
        'afree_billing' => 'billing.',
        'afree_catalog' => 'catalog.',
        'afree_sales' => 'sales.',
        'afree_inventory' => 'inventory.',
        'afree_purchase' => 'purchase.',
    ];
    $containsModuleRoute = fn ($module) => isset($activeModuleGroup[$module])
        && str_starts_with($currentRoute ?? '', $activeModuleGroup[$module]);
@endphp
@foreach($sidebarSections as $section => $group)
    @php
        $links = $workspaceGroups[$group] ?? [];
        $sectionMenus = $uiMenuGroups->get($section, collect());
        $subgroups = $sectionMenus->groupBy('moduleId');
        $sectionActive = collect($links)->contains(fn ($link) =>
            ($currentModule === $link['module'] && $currentTab === $link['tab'])
            || $containsModuleRoute($link['module']))
            || $sectionMenus->contains($containsRoute)
            || $subgroups->keys()->contains($containsModuleRoute);
    @endphp
    @if($links !== [] || $sectionMenus->isNotEmpty())
        <details class="nav-group nav-disclosure{{ $sectionActive ? ' is-current' : '' }}" data-nav-section="{{ $section }}" @if($sectionActive) open @endif>
            @include('afree::layouts.nav-disclosure-summary', ['text' => $group, 'photo' => $sectionPhotos[$section]])
            <div class="nav-disclosure-links">
                @foreach($links as $link)
                    <a class="nav-link" href="{{ route('afree.module.page', [$link['module'], $link['tab']]) }}"
                        @if(request()->url() === route('afree.module.page', [$link['module'], $link['tab']]))aria-current="page"@endif>
                        @include('afree::modules.photo-icon', ['name' => $link['tab'], 'moduleId' => $link['module'], 'size' => 24])
                        {{ $link['label'] }}
                    </a>
                @endforeach
                @foreach($subgroups as $moduleId => $menuItems)
                    @php
                        $subgroup = $subgroupLabels[$moduleId] ?? null;
                        $showSubgroup = $subgroup !== null && $menuItems->count() > 1;
                        $subgroupActive = $menuItems->contains($containsRoute) || $containsModuleRoute($moduleId);
                    @endphp
                    @if($showSubgroup)
                        <details class="nav-disclosure nav-subgroup{{ $subgroupActive ? ' is-current' : '' }}" data-nav-module="{{ $moduleId }}" @if($subgroupActive) open @endif>
                            @include('afree::layouts.nav-disclosure-summary', ['text' => $subgroup[0], 'photo' => $subgroup[1]])
                            <div class="nav-disclosure-links">
                    @endif
                    @foreach($menuItems as $menu)
                        @include('afree::layouts.ui-menu-item', ['item' => $menu])
                    @endforeach
                    @if($showSubgroup)
                            </div>
                        </details>
                    @endif
                @endforeach
            </div>
        </details>
    @endif
@endforeach
@php($otherMenus = $uiMenuGroups->except(array_keys($sidebarSections))->flatten(1))
@if($otherMenus->isNotEmpty())
    @php($otherActive = $otherMenus->contains($containsRoute))
    <details class="nav-group nav-disclosure{{ $otherActive ? ' is-current' : '' }}" data-ui-menus @if($otherActive) open @endif>
        @include('afree::layouts.nav-disclosure-summary', ['text' => 'Autres extensions', 'photo' => 'extensions'])
        <div class="nav-disclosure-links">
            @foreach($otherMenus as $menu)
                @include('afree::layouts.ui-menu-item', ['item' => $menu])
            @endforeach
        </div>
    </details>
@endif
