<?php

declare(strict_types=1);

namespace Afree\Base\Modules\Contracts;

/** An optional, read-only source for the home page; data and route stay owned by the module. */
interface WorkspacePrioritySource
{
    /**
     * Return no priority when disabled, inaccessible or empty. Check scope and access
     * before reading records. A link should open an actionable, authorized screen.
     *
     * @param list<string> $activeModules
     * @param array<string, true> $permissions Effective permissions for this organization.
     * @return array{id:string, rank:int, title:string, description:string, label:string, url:string}|null
     */
    public function priority(string $organizationId, array $activeModules, array $permissions): ?array;
}
