<?php

declare(strict_types=1);

namespace Afree\Base\Ui;

use Afree\Base\Modules\ManifestRegistry;
use Afree\Base\Tenancy\OrganizationContext;
use DomainException;
use Illuminate\Support\Facades\Route;

/**
 * Registre central des extensions d'interface (`ui_extensions`) et menus (`menus`)
 * déclarés par les modules Afree.
 *
 * Aucun nom de module métier n'est codé en dur ici : chaque module actif déclare
 * ses contributions dans son manifeste, filtrées ensuite par état actif et permissions.
 */
final class UiExtensionRegistry
{
    /** @var array<string, UiExtension> */
    private array $extensions = [];

    /** @var array<string, UiMenuItem> */
    private array $menus = [];

    /** @var array<string, true> */
    private array $seenMenuIds = [];

    private bool $booted = false;

    public function __construct(
        private readonly OrganizationContext $context,
        private readonly ManifestRegistry $manifests,
    ) {}

    /**
     * Charge automatiquement les manifestes présents dans `modules/` (une seule fois par instance).
     */
    public function ensureDiscovered(?string $modulesRoot = null): void
    {
        if ($this->booted) {
            return;
        }
        $this->booted = true;

        $root = $modulesRoot ?? base_path('modules');
        if (! is_dir($root)) {
            return;
        }

        foreach ($this->manifests->discover($root) as $manifest) {
            $this->registerManifest($manifest);
        }
    }

    /**
     * Enregistre les `ui_extensions` et `menus` déclarés dans un manifeste décodé.
     *
     * @param array<string, mixed> $manifest
     */
    public function registerManifest(array $manifest): void
    {
        $moduleId = is_string($manifest['id'] ?? null) ? $manifest['id'] : '';
        if ($moduleId === '') {
            throw new DomainException('Manifeste sans identifiant de module.');
        }

        foreach ((array) ($manifest['ui_extensions'] ?? []) as $row) {
            if (! is_array($row)) {
                continue;
            }

            $id = is_string($row['id'] ?? null) ? trim($row['id']) : '';
            $target = is_string($row['target'] ?? null) ? trim($row['target']) : '';
            $label = is_string($row['label'] ?? null) ? trim($row['label']) : '';
            $route = is_string($row['route'] ?? null) ? trim($row['route']) : '';
            $permission = is_string($row['permission'] ?? null) && $row['permission'] !== '' ? $row['permission'] : null;
            $order = is_int($row['order'] ?? null) ? $row['order'] : 100;

            if ($id === '' || $target === '' || $label === '' || $route === '') {
                throw new DomainException("Extension d'interface incomplète dans {$moduleId}.");
            }

            $this->registerExtension(new UiExtension(
                moduleId: $moduleId,
                id: $id,
                target: $target,
                label: $label,
                route: $route,
                permission: $permission,
                order: $order,
            ));
        }

        foreach ((array) ($manifest['menus'] ?? []) as $index => $row) {
            if (! is_array($row)) {
                continue;
            }
            $this->registerMenu($this->parseMenuItem($moduleId, $row, $index));
        }
    }

    public function registerExtension(UiExtension $extension): void
    {
        if (isset($this->extensions[$extension->id])) {
            throw new DomainException("Identifiant d'extension d'interface en conflit : {$extension->id}.");
        }

        $this->extensions[$extension->id] = $extension;
    }

    public function registerMenu(UiMenuItem $menu): void
    {
        $ids = [];
        $this->collectMenuIds($menu, $ids);
        foreach ($ids as $id) {
            if (isset($this->seenMenuIds[$id])) {
                throw new DomainException("Identifiant de menu en conflit : {$id}.");
            }
        }
        foreach ($ids as $id) {
            $this->seenMenuIds[$id] = true;
        }

        $this->menus[$menu->id] = $menu;
    }

    /**
     * Vérifie que toutes les routes déclarées par les extensions et menus enregistrés existent.
     */
    public function assertRoutesExist(): void
    {
        foreach ($this->extensions as $ext) {
            if (! Route::has($ext->route)) {
                throw new DomainException("Route inconnue pour l'extension {$ext->id} : {$ext->route}.");
            }
        }

        foreach ($this->menus as $menu) {
            $this->assertMenuRoutesExist($menu);
        }
    }

    /**
     * Retourne les extensions visibles pour un emplacement cible donné (ex. `organization.profile.tabs`),
     * triées par `order` puis `id`, filtrées par modules actifs et permissions.
     *
     * @param list<string> $activeModuleIds
     * @return list<UiExtension>
     */
    public function extensionsFor(string $target, int $userId, string $organizationId, array $activeModuleIds): array
    {
        $this->ensureDiscovered();
        $active = array_flip($activeModuleIds);
        $visible = [];

        foreach ($this->extensions as $ext) {
            if ($ext->target !== $target) {
                continue;
            }
            if (! isset($active[$ext->moduleId])) {
                continue;
            }
            if (! Route::has($ext->route)) {
                throw new DomainException("Route inconnue pour l'extension {$ext->id} : {$ext->route}.");
            }
            if (! $this->allowed($userId, $organizationId, $ext->permission)) {
                continue;
            }

            $visible[] = $ext;
        }

        usort($visible, static fn (UiExtension $a, UiExtension $b): int => [$a->order, $a->id] <=> [$b->order, $b->id]);

        return $visible;
    }

    /**
     * Retourne les entrées de menu visibles pour l'utilisateur et l'organisation,
     * uniquement pour les modules actifs.
     *
     * @param list<string> $activeModuleIds
     * @return list<UiMenuItem>
     */
    public function menusFor(int $userId, string $organizationId, array $activeModuleIds): array
    {
        $this->ensureDiscovered();
        $active = array_flip($activeModuleIds);
        $visible = [];

        foreach ($this->menus as $menu) {
            if (! isset($active[$menu->moduleId])) {
                continue;
            }
            $this->assertMenuRoutesExist($menu);
            $filtered = $this->filterMenu($menu, $userId, $organizationId);
            if ($filtered !== null) {
                $visible[] = $filtered;
            }
        }

        usort($visible, static fn (UiMenuItem $a, UiMenuItem $b): int => [$a->order, $a->id] <=> [$b->order, $b->id]);

        return $visible;
    }

    /**
     * Indique si un module déclare ses propres menus avec au moins une route active enregistrée.
     * Permet à l'interface hôte de ne pas dupliquer ses anciens liens d'aperçu pour ce module.
     */
    public function hasDeclaredMenus(string $moduleId): bool
    {
        $this->ensureDiscovered();

        foreach ($this->menus as $menu) {
            if ($menu->moduleId === $moduleId && $this->menuHasExistingRoute($menu)) {
                return true;
            }
        }

        return false;
    }

    public function reset(): void
    {
        $this->extensions = [];
        $this->menus = [];
        $this->seenMenuIds = [];
        $this->booted = false;
    }

    /** @param list<string> $ids */
    private function collectMenuIds(UiMenuItem $item, array &$ids): void
    {
        if (in_array($item->id, $ids, true)) {
            throw new DomainException("Identifiant de menu en conflit : {$item->id}.");
        }
        $ids[] = $item->id;
        foreach ($item->children as $child) {
            $this->collectMenuIds($child, $ids);
        }
    }

    private function allowed(int $userId, string $organizationId, ?string $permission): bool
    {
        if ($permission === null) {
            return true;
        }

        return $this->context->hasRole($userId, $organizationId, 'admin')
            || $this->context->permits($userId, $organizationId, $permission);
    }

    /** @param array<string, mixed> $row */
    private function parseMenuItem(string $moduleId, array $row, int $index, ?string $parentId = null): UiMenuItem
    {
        $prefix = $parentId ?? $moduleId.'.menu';
        $id = is_string($row['id'] ?? null) && trim($row['id']) !== ''
            ? trim($row['id'])
            : $prefix.'.'.$index;
        $label = is_string($row['label'] ?? null) ? trim($row['label']) : '';
        $route = is_string($row['route'] ?? null) && trim($row['route']) !== '' ? trim($row['route']) : null;
        $permission = is_string($row['permission'] ?? null) && $row['permission'] !== '' ? $row['permission'] : null;
        $order = is_int($row['order'] ?? null) ? $row['order'] : 100;

        $children = [];
        foreach ((array) ($row['children'] ?? []) as $childIndex => $child) {
            if (is_array($child)) {
                $children[] = $this->parseMenuItem($moduleId, $child, $childIndex, $id);
            }
        }

        if ($label === '' || ($route === null && $children === [])) {
            throw new DomainException("Entrée de menu incomplète dans {$moduleId} : {$id}.");
        }

        return new UiMenuItem(
            moduleId: $moduleId,
            id: $id,
            label: $label,
            route: $route,
            permission: $permission,
            order: $order,
            children: $children,
            section: is_string($row['section'] ?? null) ? $row['section'] : null,
            icon: is_string($row['icon'] ?? null) ? $row['icon'] : null,
        );
    }

    private function filterMenu(UiMenuItem $item, int $userId, string $organizationId): ?UiMenuItem
    {
        if (! $this->allowed($userId, $organizationId, $item->permission)) {
            return null;
        }

        $children = [];
        foreach ($item->children as $child) {
            $filteredChild = $this->filterMenu($child, $userId, $organizationId);
            if ($filteredChild !== null) {
                $children[] = $filteredChild;
            }
        }
        usort($children, static fn (UiMenuItem $a, UiMenuItem $b): int => [$a->order, $a->id] <=> [$b->order, $b->id]);

        $routeValid = false;
        if ($item->route !== null) {
            if (! Route::has($item->route)) {
                throw new DomainException("Route inconnue pour le menu {$item->id} : {$item->route}.");
            }
            $routeValid = true;
        }
        if (! $routeValid && $children === []) {
            return null;
        }

        return new UiMenuItem(
            moduleId: $item->moduleId,
            id: $item->id,
            label: $item->label,
            route: $routeValid ? $item->route : null,
            permission: $item->permission,
            order: $item->order,
            children: $children,
            section: $item->section,
            icon: $item->icon,
        );
    }

    private function assertMenuRoutesExist(UiMenuItem $item): void
    {
        if ($item->route !== null && ! Route::has($item->route)) {
            throw new DomainException("Route inconnue pour le menu {$item->id} : {$item->route}.");
        }
        foreach ($item->children as $child) {
            $this->assertMenuRoutesExist($child);
        }
    }

    private function menuHasExistingRoute(UiMenuItem $item): bool
    {
        if ($item->route !== null && Route::has($item->route)) {
            return true;
        }
        foreach ($item->children as $child) {
            if ($this->menuHasExistingRoute($child)) {
                return true;
            }
        }

        return false;
    }
}
