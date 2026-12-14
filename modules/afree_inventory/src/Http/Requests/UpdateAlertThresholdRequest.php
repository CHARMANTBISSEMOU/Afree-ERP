<?php

declare(strict_types=1);

namespace Afree\Inventory\Http\Requests;

use Afree\Inventory\Security\InventoryGate;
use Illuminate\Foundation\Http\FormRequest;

final class UpdateAlertThresholdRequest extends FormRequest
{
    public function authorize(): bool
    {
        $organizationId = $this->attributes->get('organization_id');
        if (!is_string($organizationId) || $this->user() === null) {
            return false;
        }

        return app(InventoryGate::class)->allows((int) $this->user()->id, $organizationId, 'inventory.warehouse.manage');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'organization_id' => ['prohibited'],
            'product_id' => ['required', 'uuid'],
            'warehouse_id' => ['required', 'uuid'],
            'alert_threshold' => ['nullable', 'string', 'max:20'],
        ];
    }
}
