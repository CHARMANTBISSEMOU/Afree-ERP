<?php

declare(strict_types=1);

namespace Afree\Inventory\Http\Controllers;

use Afree\Inventory\Application\StockDashboardService;
use Afree\Inventory\Security\InventoryGate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Tableau de bord du stock (écran + API JSON). */
final class DashboardController
{
    public function __construct(
        private readonly StockDashboardService $dashboard,
        private readonly InventoryGate $gate,
    ) {}

    public function index(Request $request): View
    {
        return view('inventory::dashboard.index', ['summary' => $this->dashboard->summary($this->authorize($request))]);
    }

    public function api(Request $request): JsonResponse
    {
        $summary = $this->dashboard->summary($this->authorize($request));
        foreach ($summary['top_products'] as &$product) {
            unset($product['image_url'], $product['product_page_url']);
        }

        return response()->json(['data' => $summary]);
    }

    private function authorize(Request $request): string
    {
        $org = $request->attributes->get('organization_id');
        abort_unless(is_string($org), 403);
        abort_unless($this->gate->allows((int) $request->user()->id, $org, 'inventory.stock.read'), 403);

        return $org;
    }
}
