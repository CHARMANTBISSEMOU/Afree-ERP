<?php

declare(strict_types=1);

namespace Afree\Base\Ui;

/**
 * Entrée de menu déclarée dans le manifeste d'un module (`menus`).
 */
final readonly class UiMenuItem
{
    /** @param list<UiMenuItem> $children */
    public function __construct(
        public string $moduleId,
        public string $id,
        public string $label,
        public ?string $route = null,
        public ?string $permission = null,
        public int $order = 100,
        public array $children = [],
        public ?string $section = null,
        public ?string $icon = null,
    ) {}

    /** True on a listed route, one of its detail pages, or a descendant's route. */
    public function containsRoute(?string $route): bool
    {
        if ($route !== null && $this->route !== null) {
            $prefix = str_ends_with($this->route, '.index') ? substr($this->route, 0, -5) : null;
            if ($this->route === $route || ($prefix !== null && str_starts_with($route, $prefix))) {
                return true;
            }
        }

        foreach ($this->children as $child) {
            if ($child->containsRoute($route)) {
                return true;
            }
        }

        return false;
    }

    public function url(): ?string
    {
        return $this->route !== null ? route($this->route) : null;
    }
}
