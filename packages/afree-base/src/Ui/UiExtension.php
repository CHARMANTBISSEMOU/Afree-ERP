<?php

declare(strict_types=1);

namespace Afree\Base\Ui;

/**
 * Contribution d'un module à un emplacement d'interface du socle ou d'un autre module
 * (ex. cible `organization.profile.tabs`).
 */
final readonly class UiExtension
{
    public function __construct(
        public string $moduleId,
        public string $id,
        public string $target,
        public string $label,
        public string $route,
        public ?string $permission = null,
        public int $order = 100,
    ) {}

    public function url(): string
    {
        return route($this->route);
    }
}
