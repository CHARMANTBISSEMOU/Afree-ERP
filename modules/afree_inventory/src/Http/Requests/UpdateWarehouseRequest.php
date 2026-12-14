<?php

declare(strict_types=1);

namespace Afree\Inventory\Http\Requests;

use Afree\Inventory\Application\WarehouseService;
use Afree\Inventory\Security\InventoryGate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateWarehouseRequest extends FormRequest
{
    public function authorize(): bool
    {
        $organizationId = $this->attributes->get('organization_id');
        if (!is_string($organizationId) || $this->user() === null) {
            return false;
        }

        return app(InventoryGate::class)->allows((int) $this->user()->id, $organizationId, 'inventory.warehouse.manage');
    }

    protected function prepareForValidation(): void
    {
        $merge = [];
        if ($this->has('code') && is_string($this->input('code'))) {
            $merge['code'] = WarehouseService::normalizeCode($this->input('code'));
        }
        if ($this->has('name') && is_string($this->input('name'))) {
            $merge['name'] = trim($this->input('name'));
        }
        if ($this->has('is_default')) {
            $merge['is_default'] = filter_var($this->input('is_default'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? false;
        } elseif (!$this->routeIs('inventory.api.*')) {
            // Checkbox non cochée dans le formulaire HTML
            $merge['is_default'] = false;
        }
        if ($merge !== []) {
            $this->merge($merge);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $organizationId = (string) $this->attributes->get('organization_id');
        $warehouseId = (string) $this->route('warehouse');

        return [
            'organization_id' => ['prohibited'],
            'code' => [
                'sometimes',
                'required',
                'string',
                'max:40',
                'regex:/^[A-Z0-9][A-Z0-9._-]{0,39}$/D',
                Rule::unique('inventory_warehouses', 'code')
                    ->where('organization_id', $organizationId)
                    ->ignore($warehouseId),
            ],
            'name' => [
                'sometimes',
                'required',
                'string',
                'max:120',
                Rule::unique('inventory_warehouses', 'name')
                    ->where('organization_id', $organizationId)
                    ->ignore($warehouseId),
            ],
            'location' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'status' => ['sometimes', 'required', 'in:active,inactive'],
            'is_default' => ['nullable', 'boolean'],
            'selection_priority' => ['nullable', 'integer', 'min:1', 'max:9999'],
            'selection_notes' => ['nullable', 'string', 'max:255'],
        ];
    }
}
