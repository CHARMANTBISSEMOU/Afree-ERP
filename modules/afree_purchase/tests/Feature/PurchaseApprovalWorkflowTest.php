<?php

declare(strict_types=1);

namespace Afree\Purchase\Tests\Feature;

use Afree\Purchase\Tests\Support\PurchaseTestHelpers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class PurchaseApprovalWorkflowTest extends TestCase
{
    use PurchaseTestHelpers;
    use RefreshDatabase;

    private const API = '/api/v1/purchase/';

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('b', 32))]);
        $this->app->setLocale('fr');
    }

    public function test_order_below_threshold_opens_automatically_upon_submit(): void
    {
        $org = $this->createOrganization();
        $supplierId = $this->createSupplier($org);
        $productId = $this->createProduct($org, 'THR-LOW', '40000');

        $this->actingAsWithPermissions($org, ['purchase.approval.manage']);
        $this->postJson(self::API.'approval-rules', [
            'name' => 'Approbation >= 100 000 XAF',
            'min_amount' => '100000.00',
            'required_approvals' => 1,
        ])->assertCreated();

        $this->actingAsWithPermissions($org, ['purchase.order.create', 'purchase.order.submit', 'purchase.order.read']);
        $orderId = (string) $this->postJson(self::API.'orders', [
            'supplier_id' => $supplierId,
            'lines' => [['product_id' => $productId, 'ordered_qty' => '2', 'negotiated_unit_price' => '40000']],
        ])->assertCreated()->json('data.id');

        $this->postJson(self::API."orders/{$orderId}/submit")
            ->assertOk()
            ->assertJsonPath('data.status', 'open')
            ->assertJsonPath('data.required_approvals', 0)
            ->assertJsonPath('data.approval_threshold_snapshot', null);
    }

    public function test_order_equal_to_the_rule_minimum_requires_approval(): void
    {
        $org = $this->createOrganization();
        $supplierId = $this->createSupplier($org);
        $productId = $this->createProduct($org, 'THR-EQUAL', '50000');

        $this->actingAsWithPermissions($org, ['purchase.approval.manage']);
        $this->postJson(self::API.'approval-rules', [
            'name' => 'Seuil inclusif',
            'min_amount' => '100000.00',
            'required_approvals' => 1,
        ])->assertCreated();

        $this->actingAsWithPermissions($org, ['purchase.order.create', 'purchase.order.submit']);
        $orderId = (string) $this->postJson(self::API.'orders', [
            'supplier_id' => $supplierId,
            'lines' => [['product_id' => $productId, 'ordered_qty' => '2', 'negotiated_unit_price' => '50000']],
        ])->assertCreated()->json('data.id');

        $this->postJson(self::API."orders/{$orderId}/submit")
            ->assertOk()
            ->assertJsonPath('data.status', 'pending_approval')
            ->assertJsonPath('data.approval_threshold_snapshot', '100000.00');
    }

    public function test_author_cannot_approve_own_order_even_with_approve_permission_and_admin_role(): void
    {
        $org = $this->createOrganization();
        $supplierId = $this->createSupplier($org);
        $productId = $this->createProduct($org, 'SELF-APP', '150000');

        $this->actingAsWithPermissions($org, ['purchase.approval.manage']);
        $this->postJson(self::API.'approval-rules', [
            'name' => 'Seuil standard',
            'min_amount' => '100000.00',
            'required_approvals' => 1,
        ])->assertCreated();

        // L'auteur possède le rôle 'admin' ET toutes les permissions, y compris purchase.order.approve.
        $author = $this->createUserWithPermissions($org, [
            'purchase.order.read',
            'purchase.order.create',
            'purchase.order.submit',
            'purchase.order.approve',
        ], includeModuleRead: true, roleCode: 'admin');
        $this->actingAs($author)->withSession(['organization_id' => $org]);

        $orderId = (string) $this->postJson(self::API.'orders', [
            'supplier_id' => $supplierId,
            'lines' => [['product_id' => $productId, 'ordered_qty' => '1', 'negotiated_unit_price' => '150000']],
        ])->assertCreated()->json('data.id');

        $this->postJson(self::API."orders/{$orderId}/submit")
            ->assertOk()
            ->assertJsonPath('data.status', 'pending_approval')
            ->assertJsonPath('data.approval_threshold_snapshot', '100000.00');

        // Auto-approbation systématiquement refusée.
        $this->postJson(self::API."orders/{$orderId}/approve")
            ->assertForbidden()
            ->assertJsonPath('code', 'purchase.self_approval_forbidden');

        $this->assertSame(0, DB::table('purchase_order_approvals')->where('purchase_order_id', $orderId)->count());
        $this->getJson(self::API."orders/{$orderId}")
            ->assertOk()
            ->assertJsonPath('data.status', 'pending_approval');

        // Un autre utilisateur autorisé peut approuver et ouvrir la commande.
        $approver = $this->actingAsWithPermissions($org, ['purchase.order.approve', 'purchase.order.read']);
        $this->postJson(self::API."orders/{$orderId}/approve", ['reason' => 'Budget validé'])
            ->assertOk()
            ->assertJsonPath('data.status', 'open')
            ->assertJsonPath('data.approved_by', $approver->id);
    }

    public function test_web_next_step_shows_only_actions_the_current_person_can_complete(): void
    {
        $org = $this->createOrganization();
        $supplier = $this->createSupplier($org);
        $product = $this->createProduct($org);
        $this->actingAsWithPermissions($org, ['purchase.approval.manage']);
        $this->postJson(self::API.'approval-rules', [
            'name' => 'Double approbation',
            'min_amount' => '1000.00',
            'required_approvals' => 2,
        ])->assertCreated();

        $author = $this->actingAsWithPermissions($org, [
            'purchase.order.create', 'purchase.order.read', 'purchase.order.submit', 'purchase.order.approve',
        ]);
        $order = $this->postJson(self::API.'orders', [
            'supplier_id' => $supplier,
            'lines' => [['product_id' => $product, 'ordered_qty' => '2', 'negotiated_unit_price' => '1000']],
        ])->assertCreated()->json('data.id');
        $show = route('purchase.orders.show', $order);
        $submit = route('purchase.orders.submit', $order);
        $approve = route('purchase.orders.approve', $order);
        $cancel = route('purchase.orders.cancel', $order);
        $this->get($show)->assertOk()->assertSee('Suite de la commande')->assertSee($submit)->assertDontSee($approve);

        $this->actingAsWithPermissions($org, ['purchase.order.read']);
        $this->get($show)->assertOk()->assertSee('Une personne autorisée doit soumettre')->assertDontSee($submit);

        $this->actingAs($author);
        $this->post($submit)->assertRedirect($show);
        $this->get($show)->assertOk()->assertSee('Approbations restantes : 2')
            ->assertSee('L’auteur ne peut pas approuver')->assertDontSee($approve)->assertDontSee('#purchase-receive');

        $this->actingAsWithPermissions($org, ['purchase.order.read', 'purchase.order.approve']);
        $this->get($show)->assertOk()->assertSee($approve);
        $this->post($approve)->assertRedirect($show);
        $this->get($show)->assertOk()->assertSee('Approbations restantes : 1')
            ->assertSee('Votre approbation est enregistrée')->assertDontSee($approve);

        $this->actingAsWithPermissions($org, ['purchase.order.read', 'purchase.order.approve', 'purchase.order.cancel', 'purchase.receipt.create']);
        $this->post($approve)->assertRedirect($show);
        $this->get($show)->assertOk()->assertSee('La commande est ouverte')
            ->assertSee('Activez les modules Stocks et Catalogue')->assertDontSee('#purchase-receive');

        $this->post($cancel)->assertRedirect($show);
        $this->get($show)->assertOk()->assertSee('La commande est annulée')->assertDontSee('#purchase-receive');
    }

    public function test_multi_approval_threshold_requires_distinct_non_author_approvers(): void
    {
        $org = $this->createOrganization();
        $supplierId = $this->createSupplier($org);
        $productId = $this->createProduct($org, 'MULTI-APP', '300000');

        $this->actingAsWithPermissions($org, ['purchase.approval.manage']);
        $this->postJson(self::API.'approval-rules', [
            'name' => 'Double approbation >= 500 000 XAF',
            'min_amount' => '500000.00',
            'required_approvals' => 2,
        ])->assertCreated();

        $this->actingAsWithPermissions($org, ['purchase.order.create', 'purchase.order.submit']);
        $orderId = (string) $this->postJson(self::API.'orders', [
            'supplier_id' => $supplierId,
            'lines' => [['product_id' => $productId, 'ordered_qty' => '2', 'negotiated_unit_price' => '300000']],
        ])->assertCreated()->json('data.id');

        $this->postJson(self::API."orders/{$orderId}/submit")
            ->assertOk()
            ->assertJsonPath('data.status', 'pending_approval')
            ->assertJsonPath('data.required_approvals', 2);

        // Premier approbateur distinct : reste pending_approval.
        $this->actingAsWithPermissions($org, ['purchase.order.approve']);
        $this->postJson(self::API."orders/{$orderId}/approve")
            ->assertOk()
            ->assertJsonPath('data.status', 'pending_approval');

        // Même approbateur ne peut pas approuver deux fois.
        $this->postJson(self::API."orders/{$orderId}/approve")
            ->assertUnprocessable()
            ->assertJsonPath('code', 'purchase.already_approved_by_actor');

        // Deuxième approbateur distinct : la commande passe à open.
        $this->actingAsWithPermissions($org, ['purchase.order.approve']);
        $this->postJson(self::API."orders/{$orderId}/approve")
            ->assertOk()
            ->assertJsonPath('data.status', 'open');

        $this->assertSame(2, DB::table('purchase_order_approvals')->where('purchase_order_id', $orderId)->count());
    }
}
