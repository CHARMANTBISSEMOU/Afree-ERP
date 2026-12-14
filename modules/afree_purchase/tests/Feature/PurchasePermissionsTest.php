<?php

declare(strict_types=1);

namespace Afree\Purchase\Tests\Feature;

use Afree\Purchase\Application\ApprovalRuleService;
use Afree\Purchase\Application\PurchaseOrderService;
use Afree\Purchase\Tests\Support\PurchaseTestHelpers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

final class PurchasePermissionsTest extends TestCase
{
    use PurchaseTestHelpers;
    use RefreshDatabase;

    private const API = '/api/v1/purchase/';

    private const WEB = '/espace/afree_purchase/';

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('a', 32))]);
        $this->app->setLocale('fr');
    }

    public function test_unauthenticated_requests_are_rejected(): void
    {
        $fakeId = (string) Str::uuid();

        $this->getJson(self::API.'orders')->assertUnauthorized();
        $this->postJson(self::API.'orders', [])->assertUnauthorized();
        $this->postJson(self::API."orders/{$fakeId}/submit")->assertUnauthorized();
        $this->postJson(self::API."orders/{$fakeId}/approve")->assertUnauthorized();
        $this->postJson(self::API."orders/{$fakeId}/cancel")->assertUnauthorized();
        $this->postJson(self::API."orders/{$fakeId}/receipts", [])->assertUnauthorized();
        $this->getJson(self::API.'approval-rules')->assertUnauthorized();
        $this->postJson(self::API.'approval-rules', [])->assertUnauthorized();
        $this->get(self::WEB.'commandes')->assertRedirect();
    }

    public function test_inactive_module_and_missing_module_read_permission_are_enforced(): void
    {
        $org = $this->createOrganization(activatePurchase: false);
        $user = $this->createUserWithPermissions($org, ['purchase.order.read'], includeModuleRead: true);
        $this->actingAs($user)->withSession(['organization_id' => $org]);

        $this->getJson(self::API.'orders')->assertNotFound();

        $this->setModuleState($org, 'afree_purchase', 'active');
        $withoutModuleRead = $this->createUserWithPermissions($org, ['purchase.order.read'], includeModuleRead: false);
        $this->actingAs($withoutModuleRead)->withSession(['organization_id' => $org]);
        $this->getJson(self::API.'orders')->assertForbidden();
    }

    public function test_purchase_web_work_queues_require_their_declared_permissions(): void
    {
        $org = $this->createOrganization();
        $supplier = $this->createSupplier($org);
        $product = $this->createProduct($org, 'WEB-PURCHASE', '2500');

        $this->actingAsWithPermissions($org, ['purchase.order.read']);
        $this->get(self::WEB.'commandes')->assertOk();
        $this->get(self::WEB.'commandes/creer')->assertForbidden();
        $this->get(self::WEB.'approbations')->assertForbidden();
        $this->get(self::WEB.'receptions')->assertForbidden();

        $this->actingAsWithPermissions($org, ['purchase.order.create']);
        $this->get(self::WEB.'commandes/creer')->assertOk()
            ->assertSee('WEB-PURCHASE')
            ->assertSee('value="'.$supplier.'"', false)
            ->assertDontSee('Il faut au moins un fournisseur actif');
        $deliveryDate = now()->addDays(7)->toDateString();
        $this->postJson(self::API.'orders', [
            'supplier_id' => $supplier,
            'expected_delivery_date' => $deliveryDate,
            'lines' => [
                ['product_id' => $product, 'ordered_qty' => '2', 'negotiated_unit_price' => '2500'],
                ['product_id' => '', 'ordered_qty' => '', 'negotiated_unit_price' => '', 'tax_rate' => '0'],
            ],
        ])->assertCreated()->assertJsonCount(1, 'data.lines')->assertJsonPath('data.expected_delivery_date', $deliveryDate);

        $this->actingAsWithPermissions($org, ['purchase.order.approve']);
        $this->get(self::WEB.'approbations')->assertOk();

        $this->actingAsWithPermissions($org, ['purchase.receipt.create']);
        $this->get(self::WEB.'receptions')->assertOk();
    }

    public function test_create_form_explains_when_no_supplier_or_article_is_available(): void
    {
        $org = $this->createOrganization();
        $this->actingAsWithPermissions($org, ['purchase.order.create']);
        $this->get(self::WEB.'commandes/creer')->assertOk()
            ->assertSee('Il faut au moins un fournisseur actif et un article actif')
            ->assertSee('disabled>Enregistrer le brouillon', false);
    }

    public function test_all_seven_permissions_are_strictly_enforced_without_hardcoded_role_bypass(): void
    {
        $org = $this->createOrganization();
        $supplierId = $this->createSupplier($org);
        $productId = $this->createProduct($org, 'PERM-1', '150000');
        $warehouseId = (string) Str::uuid();
        $this->bindFakeStockReceiver();

        // Un rôle nommé "admin" sans les permissions purchase.* déclarées doit être refusé.
        $adminWithoutPerms = $this->createUserWithPermissions($org, [], includeModuleRead: true, roleCode: 'admin');
        $this->actingAs($adminWithoutPerms)->withSession(['organization_id' => $org]);
        $this->getJson(self::API.'orders')->assertForbidden();
        $this->getJson(self::API.'approval-rules')->assertForbidden();

        // 1. purchase.approval.manage
        $this->actingAsWithPermissions($org, ['purchase.order.read']);
        $this->getJson(self::API.'approval-rules')->assertForbidden();
        $this->postJson(self::API.'approval-rules', [
            'name' => 'Seuil 100k',
            'min_amount' => '100000',
            'required_approvals' => 1,
        ])->assertForbidden();

        $this->actingAsWithPermissions($org, ['purchase.approval.manage']);
        $this->get(self::WEB.'regles-approbation')->assertOk();
        $ruleId = $this->postJson(self::API.'approval-rules', [
            'name' => 'Seuil 100k',
            'min_amount' => '100000',
            'required_approvals' => 1,
        ])->assertCreated()->json('data.id');
        $this->patchJson(self::API."approval-rules/{$ruleId}", ['name' => 'Seuil >= 100k'])->assertOk();

        // 2. purchase.order.create (refusé avec uniquement purchase.order.read)
        $this->actingAsWithPermissions($org, ['purchase.order.read']);
        $this->getJson(self::API.'orders')->assertOk();
        $this->get(self::WEB.'commandes')->assertOk();
        $this->postJson(self::API.'orders', [
            'supplier_id' => $supplierId,
            'lines' => [['product_id' => $productId, 'ordered_qty' => '1', 'negotiated_unit_price' => '150000']],
        ])->assertForbidden();

        $creator = $this->actingAsWithPermissions($org, ['purchase.order.create']);
        $orderResponse = $this->postJson(self::API.'orders', [
            'supplier_id' => $supplierId,
            'lines' => [['product_id' => $productId, 'ordered_qty' => '2', 'negotiated_unit_price' => '150000']],
        ])->assertCreated();
        $orderId = (string) $orderResponse->json('data.id');
        $orderLineId = (string) $orderResponse->json('data.lines.0.id');

        // 3. purchase.order.read (refusé à qui n'a que purchase.order.create)
        $this->getJson(self::API.'orders')->assertForbidden();
        $this->getJson(self::API."orders/{$orderId}")->assertForbidden();

        $this->actingAsWithPermissions($org, ['purchase.order.read']);
        $this->getJson(self::API."orders/{$orderId}")->assertOk();

        // 4. purchase.order.submit
        $this->actingAsWithPermissions($org, ['purchase.order.create']);
        $this->postJson(self::API."orders/{$orderId}/submit")->assertForbidden();

        $this->actingAsWithPermissions($org, ['purchase.order.submit']);
        $this->postJson(self::API."orders/{$orderId}/submit")
            ->assertOk()
            ->assertJsonPath('data.status', 'pending_approval');

        // 5. purchase.order.approve (par un utilisateur différent de l'auteur)
        $this->actingAsWithPermissions($org, ['purchase.order.submit']);
        $this->postJson(self::API."orders/{$orderId}/approve")->assertForbidden();

        $approver = $this->actingAsWithPermissions($org, ['purchase.order.approve']);
        $this->assertNotSame($creator->id, $approver->id);
        $this->postJson(self::API."orders/{$orderId}/approve")
            ->assertOk()
            ->assertJsonPath('data.status', 'open');

        // 6. purchase.receipt.create
        $this->actingAsWithPermissions($org, ['purchase.order.read']);
        $this->postJson(self::API."orders/{$orderId}/receipts", [
            'warehouse_id' => $warehouseId,
            'idempotency_key' => 'perm-rec-1',
            'lines' => [['purchase_order_line_id' => $orderLineId, 'quantity' => '1']],
        ])->assertForbidden();

        $this->actingAsWithPermissions($org, ['purchase.receipt.create']);
        $this->postJson(self::API."orders/{$orderId}/receipts", [
            'warehouse_id' => $warehouseId,
            'idempotency_key' => 'perm-rec-1',
            'lines' => [['purchase_order_line_id' => $orderLineId, 'quantity' => '1']],
        ])->assertCreated();

        // 7. purchase.order.cancel
        $this->actingAsWithPermissions($org, ['purchase.receipt.create']);
        $this->postJson(self::API."orders/{$orderId}/cancel")->assertForbidden();

        $this->actingAsWithPermissions($org, ['purchase.order.cancel']);
        $this->postJson(self::API."orders/{$orderId}/cancel")
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');
    }

    public function test_cross_organization_access_and_references_are_blocked(): void
    {
        $orgA = $this->createOrganization();
        $orgB = $this->createOrganization();

        $supplierA = $this->createSupplier($orgA, 'Fournisseur Org A');
        $productA = $this->createProduct($orgA, 'ORG-A-1', '120000');
        $supplierB = $this->createSupplier($orgB, 'Fournisseur Org B');
        $productB = $this->createProduct($orgB, 'ORG-B-1', '120000');

        $ruleA = app(ApprovalRuleService::class)->create($orgA, [
            'name' => 'Règle A',
            'min_amount' => '100000',
            'required_approvals' => 1,
        ]);

        $creatorA = $this->createUserWithPermissions($orgA, ['purchase.order.create']);
        $orderA = app(PurchaseOrderService::class)->create(
            $orgA,
            $supplierA,
            'XAF',
            [['product_id' => $productA, 'ordered_qty' => '2', 'negotiated_unit_price' => '120000']],
            (int) $creatorA->id
        );

        // Utilisateur dans Org B avec toutes les permissions : ne peut ni lire, ni modifier, ni réceptionner Org A.
        $this->bindFakeStockReceiver();
        $this->actingAsWithPermissions($orgB, [
            'purchase.order.read',
            'purchase.order.create',
            'purchase.order.submit',
            'purchase.order.approve',
            'purchase.order.cancel',
            'purchase.receipt.create',
            'purchase.approval.manage',
        ]);

        $this->getJson(self::API."orders/{$orderA->id}")->assertNotFound();
        $this->postJson(self::API."orders/{$orderA->id}/submit")->assertNotFound();
        $this->postJson(self::API."orders/{$orderA->id}/approve")->assertNotFound();
        $this->postJson(self::API."orders/{$orderA->id}/cancel")->assertNotFound();
        $this->postJson(self::API."orders/{$orderA->id}/receipts", [
            'warehouse_id' => (string) Str::uuid(),
            'idempotency_key' => 'cross-org-rec',
            'lines' => [['purchase_order_line_id' => $orderA->lines->first()->id, 'quantity' => '1']],
        ])->assertNotFound();
        $this->patchJson(self::API."approval-rules/{$ruleA->id}", ['name' => 'Piraté'])->assertNotFound();

        // Tentative de référencer un fournisseur ou produit d'Org A depuis Org B.
        $this->postJson(self::API.'orders', [
            'supplier_id' => $supplierA,
            'lines' => [['product_id' => $productB, 'ordered_qty' => '1', 'negotiated_unit_price' => '1000']],
        ])->assertNotFound()->assertJsonPath('code', 'purchase.supplier_not_found');

        $this->postJson(self::API.'orders', [
            'supplier_id' => $supplierB,
            'lines' => [['product_id' => $productA, 'ordered_qty' => '1', 'negotiated_unit_price' => '1000']],
        ])->assertUnprocessable()->assertJsonPath('code', 'purchase.product_not_found');
    }
}
