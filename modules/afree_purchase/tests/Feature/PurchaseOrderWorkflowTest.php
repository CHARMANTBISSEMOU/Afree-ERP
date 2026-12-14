
<?php

declare(strict_types=1);

namespace Afree\Purchase\Tests\Feature;

use Afree\Purchase\Tests\Support\PurchaseTestHelpers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class PurchaseOrderWorkflowTest extends TestCase
{
    use PurchaseTestHelpers;
    use RefreshDatabase;

    private const API = '/api/v1/purchase/';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.key' => 'base64:'.base64_encode(str_repeat('b', 32)),
        ]);

        $this->app->setLocale('fr');
    }

    public function test_valid_order_is_created_as_draft(): void
    {
        $org = $this->createOrganization();
        $supplierId = $this->createSupplier($org);
        $productId = $this->createProduct($org);

        $this->actingAsWithPermissions($org, [
            'purchase.order.create',
            'purchase.order.read',
        ]);

        $response = $this->postJson(self::API.'orders', [
            'supplier_id' => $supplierId,
            'lines' => [
                [
                    'product_id' => $productId,
                    'ordered_qty' => '2',
                    'negotiated_unit_price' => '10000',
                ],
            ],
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.status', 'draft');

        $orderId = $response->json('data.id');

        $this->assertDatabaseHas('purchase_orders', [
            'id' => $orderId,
            'organization_id' => $org,
            'status' => 'draft',
        ]);

        $this->assertSame(
            1,
            DB::table('purchase_order_lines')
                ->where('purchase_order_id', $orderId)
                ->count()
        );
    }

    public function test_order_without_lines_is_rejected(): void
    {
        $org = $this->createOrganization();
        $supplierId = $this->createSupplier($org);

        $this->actingAsWithPermissions($org, [
            'purchase.order.create',
        ]);

        $this->postJson(self::API.'orders', [
            'supplier_id' => $supplierId,
            'lines' => [],
        ])->assertUnprocessable();

        $this->assertSame(
            0,
            DB::table('purchase_orders')
                ->where('organization_id', $org)
                ->count()
        );
    }

    public function test_order_cannot_be_accessed_from_another_organization(): void
    {
        $orgA = $this->createOrganization();
        $supplierId = $this->createSupplier($orgA);
        $productId = $this->createProduct($orgA);

        $this->actingAsWithPermissions($orgA, [
            'purchase.order.create',
            'purchase.order.read',
        ]);

        $orderId = (string) $this->postJson(self::API.'orders', [
            'supplier_id' => $supplierId,
            'lines' => [
                [
                    'product_id' => $productId,
                    'ordered_qty' => '1',
                    'negotiated_unit_price' => '10000',
                ],
            ],
        ])->assertCreated()->json('data.id');

        $orgB = $this->createOrganization();

        $this->actingAsWithPermissions($orgB, [
            'purchase.order.read',
        ]);

        $this->getJson(self::API."orders/{$orderId}")
            ->assertNotFound();
    }
}
