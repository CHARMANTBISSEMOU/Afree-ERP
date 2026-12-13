<?php

declare(strict_types=1);

namespace Afree\Inventory\Database\Factories;

use Illuminate\Support\Str;

final class WarehouseFactory
{
    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    public static function sample(string $organizationId, array $overrides = []): array
    {
        $suffix = strtoupper(Str::random(4));
        $now = now();

        return $overrides + [
            'id' => (string) Str::uuid(),
            'organization_id' => $organizationId,
            'code' => 'ENT-'.$suffix,
            'name' => 'Entrepôt '.$suffix,
            'location' => 'Zone logistique fictive',
            'description' => null,
            'status' => 'active',
            'is_default' => false,
            'selection_priority' => 100,
            'selection_notes' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }
}
