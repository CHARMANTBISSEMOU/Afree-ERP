<?php

declare(strict_types=1);

namespace Afree\Inventory\Http\Resources;

use Afree\Inventory\Contracts\Dto\WarehouseSummary;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class WarehouseResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $item = $this->resource;

        if ($item instanceof WarehouseSummary) {
            return [
                'id' => $item->id,
                'code' => $item->code,
                'name' => $item->name,
                'location' => $item->location,
                'status' => $item->status,
                'is_default' => $item->isDefault,
                'selection_priority' => $item->selectionPriority,
                'selection_notes' => $item->selectionNotes,
            ];
        }

        return [
            'id' => $item->id,
            'code' => $item->code,
            'name' => $item->name,
            'location' => $item->location ?? null,
            'description' => $item->description ?? null,
            'status' => $item->status,
            'is_default' => (bool) $item->is_default,
            'selection_priority' => (int) $item->selection_priority,
            'selection_notes' => $item->selection_notes ?? null,
            'created_at' => $item->created_at ?? null,
            'updated_at' => $item->updated_at ?? null,
        ];
    }
}
