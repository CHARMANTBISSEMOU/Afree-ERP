<?php

declare(strict_types=1);

namespace Afree\Inventory\Http\Controllers;

use Afree\Catalog\Contracts\Services\ProductQuery;
use Afree\Inventory\Application\StockAlertService;
use Afree\Inventory\Application\StockLevelService;
use Afree\Inventory\Application\WarehouseService;
use Afree\Inventory\Domain\InventoryException;
use Afree\Inventory\Domain\Quantity;
use Afree\Inventory\Security\InventoryGate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;

/**
 * Écran « Alertes de stock » :
 * 1. les notifications reçues (créées quand un article passe sous son seuil), à marquer comme vues ;
 * 2. la situation actuelle : articles dont le disponible est au seuil ou en dessous.
 */
final class AlertController
{
    public function __construct(
        private readonly StockAlertService $alerts,
        private readonly StockLevelService $stockLevels,
        private readonly WarehouseService $warehouses,
        private readonly ProductQuery $products,
        private readonly InventoryGate $gate,
    ) {}

    public function index(Request $request): View
    {
        $org = $this->authorize($request);
        $userId = (int) $request->user()->id;
        $filters = $request->validate(['warehouse_id' => 'nullable|uuid']);

        $warehouses = $this->warehouses->list($org, activeOnly: false);
        $warehouseNames = [];
        foreach ($warehouses as $warehouse) {
            $warehouseNames[$warehouse->id] = $warehouse->code.' · '.$warehouse->name;
        }

        // 1. Notifications (non vues d'abord).
        $productNames = [];
        $notifications = array_map(function (object $alert) use ($org, $warehouseNames, &$productNames): array {
            if (!array_key_exists($alert->product_id, $productNames)) {
                $product = $this->products->findHistorical($org, $alert->product_id);
                $productNames[$alert->product_id] = $product === null ? 'Article introuvable' : $product->sku.' · '.$product->name;
            }

            return [
                'id' => $alert->id,
                'date' => Carbon::parse($alert->created_at)->format('d/m/Y H:i'),
                'product' => $productNames[$alert->product_id],
                'warehouse' => $warehouseNames[$alert->warehouse_id] ?? '—',
                'available' => Quantity::fromDatabase($alert->available_qty)->display(),
                'threshold' => Quantity::fromDatabase($alert->alert_threshold)->display(),
                'open' => $alert->status === 'open',
            ];
        }, $this->alerts->recent($org));

        // 2. Situation actuelle : niveaux au seuil ou en dessous.
        $result = $this->stockLevels->listLevels($org, [
            'warehouse_id' => $filters['warehouse_id'] ?? null,
            'low_stock' => true,
            'state' => 'active',
            'sort' => 'available_asc',
        ], 50);

        // Manque = seuil − disponible : la quantité minimale à faire rentrer.
        $paginator = $result['paginator'];
        $paginator->setCollection($paginator->getCollection()->map(static function (array $level): array {
            $threshold = Quantity::fromDatabase($level['alert_threshold']);
            $available = Quantity::fromDatabase($level['available_quantity']);
            $missing = $available->isLessThan($threshold) ? $threshold->subtract($available) : Quantity::zero();
            $level['missing_display'] = $missing->display($level['allowed_decimals']);
            $level['out_of_stock'] = $available->isZero();

            return $level;
        }));

        return view('inventory::alerts.index', [
            'notifications' => $notifications,
            'levels' => $paginator,
            'warehouses' => $warehouses,
            'filters' => $filters,
            'canMove' => $this->gate->allows($userId, $org, 'inventory.movement.create'),
            // Lien vers le Réapprovisionnement des Achats seulement si ce module existe (on n'y touche pas).
            'reorderUrl' => Route::has('purchase.reorder.index') ? route('purchase.reorder.index') : null,
        ]);
    }

    /** Marque une notification comme vue. */
    public function acknowledge(Request $request, string $alert): RedirectResponse
    {
        $org = $this->authorize($request);

        try {
            $this->alerts->acknowledge($org, $alert, (int) $request->user()->id);
        } catch (InventoryException $e) {
            abort($e->status);
        }

        return redirect()->route('inventory.alerts.index')->with('inventory_notice', 'Alerte marquée comme vue.');
    }

    /** Marque toutes les notifications comme vues. */
    public function acknowledgeAll(Request $request): RedirectResponse
    {
        $org = $this->authorize($request);
        $count = $this->alerts->acknowledgeAll($org, (int) $request->user()->id);

        return redirect()->route('inventory.alerts.index')
            ->with('inventory_notice', $count === 0 ? 'Aucune nouvelle alerte.' : $count.' alerte(s) marquée(s) comme vue(s).');
    }

    private function authorize(Request $request): string
    {
        $org = $request->attributes->get('organization_id');
        abort_unless(is_string($org), 403);
        abort_unless($this->gate->allows((int) $request->user()->id, $org, 'inventory.stock.read'), 403);

        return $org;
    }
}
