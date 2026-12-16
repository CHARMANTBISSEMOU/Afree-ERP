<?php

declare(strict_types=1);

namespace Afree\Inventory\Application;

use Afree\Base\Modules\Contracts\WorkspacePrioritySource;
use Afree\Base\Modules\ModuleLifecycle;
use Illuminate\Support\Facades\Route;

final readonly class StockAlertWorkspacePriority implements WorkspacePrioritySource
{
    public function __construct(private StockAlertService $alerts) {}

    public function priority(string $organizationId, array $activeModules, array $permissions): ?array
    {
        if (! in_array('afree_inventory', $activeModules, true)
            || ! in_array('afree_catalog', $activeModules, true)
            || (! isset($permissions[ModuleLifecycle::permission('afree_inventory')])
                && ! isset($permissions[ModuleLifecycle::permission('afree_stock')]))
            || ! isset($permissions['inventory.stock.read'])
            || ! Route::has('inventory.alerts.index')
            || $this->alerts->openCount($organizationId) === 0) {
            return null;
        }

        return [
            'id' => 'stock-alerts',
            'rank' => 30,
            'title' => 'Alertes de stock non lues',
            'description' => 'Des notifications Stocks sont encore à consulter.',
            'label' => 'Voir les alertes de stock',
            'url' => route('inventory.alerts.index'),
        ];
    }
}
