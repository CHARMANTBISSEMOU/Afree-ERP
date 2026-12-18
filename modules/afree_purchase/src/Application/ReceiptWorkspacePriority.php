<?php

declare(strict_types=1);

namespace Afree\Purchase\Application;

use Afree\Base\Modules\Contracts\WorkspacePrioritySource;
use Afree\Base\Modules\ModuleLifecycle;
use Afree\Purchase\Infrastructure\Models\PurchaseOrder;
use Illuminate\Support\Facades\Route;

final class ReceiptWorkspacePriority implements WorkspacePrioritySource
{
    public function priority(string $organizationId, array $activeModules, array $permissions): ?array
    {
        if (! in_array('afree_purchase', $activeModules, true)
            || ! in_array('afree_inventory', $activeModules, true)
            || ! in_array('afree_catalog', $activeModules, true)
            || (! isset($permissions[ModuleLifecycle::permission('afree_purchase')])
                && ! isset($permissions[ModuleLifecycle::permission('afree_purchases')]))
            || ! isset($permissions['purchase.receipt.create'], $permissions['purchase.order.read'])
            || ! Route::has('purchase.receipts.index')
            || ! Route::has('purchase.orders.show')
            || ! PurchaseOrder::query()->receivableFor($organizationId)
                ->whereHas('lines', static fn ($lines) => $lines
                    ->where('organization_id', $organizationId)->where('remaining_qty', '>', 0))
                ->exists()) {
            return null;
        }

        return [
            'id' => 'pending-receipts',
            'rank' => 20,
            'title' => 'Commandes à réceptionner',
            'description' => 'Des commandes fournisseurs ont encore des quantités à recevoir.',
            'label' => 'Ouvrir les réceptions',
            'url' => route('purchase.receipts.index'),
        ];
    }
}
