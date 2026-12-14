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

    public function url(): ?string
    {
        return $this->route !== null ? route($this->route) : null;
    }
}
