<?php

declare(strict_types=1);

namespace Afree\Purchase\Tests\Feature;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Purchase\Tests\Support\PurchaseTestHelpers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class PurchaseInlineArticleTest extends TestCase
{
    use PurchaseTestHelpers;
    use RefreshDatabase;

    public function test_new_catalogue_article_is_authorized_and_usable_on_purchase_order_without_price_rights(): void
    {
        $org = $this->createOrganization();
        $myPermissions = ['purchase.order.create', 'purchase.order.read', ModuleLifecycle::permission('afree_catalog'), 'catalog.product.read'];
        $this->actingAsWithPermissions($org, [...$myPermissions, 'catalog.unit.manage']);
        $unit = $this->postJson('/api/v1/catalog/units', ['code' => 'PC', 'name' => 'Pièce'])->assertCreated()->json('id');

        $article = ['sku' => 'ACHAT-PC', 'name' => 'Carton de recette', 'type' => 'stockable', 'unit_id' => $unit];
        $catalogUrl = route('catalog.api.products.store');
        $orderForm = route('purchase.orders.create');
        $supplierPayload = ['kind' => 'company', 'name' => 'Fournisseur nouveau', 'is_supplier' => true];
        $this->get($orderForm)->assertOk()->assertDontSee('Créer un article stockable')
            ->assertDontSee('Créer un fournisseur sans quitter l’achat');
        $this->postJson($catalogUrl, $article)->assertForbidden();
        $this->postJson(route('partners.suppliers.store'), $supplierPayload)->assertForbidden();

        $this->actingAsWithPermissions($org, [
            ...$myPermissions, 'catalog.product.create', 'catalog.unit.manage',
            ModuleLifecycle::permission('afree_partners'), 'partners.supplier.create',
        ]);
        $this->get($orderForm)->assertOk()->assertSee('Créer un article stockable')->assertSee('purchase-article-inline.js')
            ->assertSee('Créer un fournisseur sans quitter l’achat')->assertSee('Gérer les unités du Catalogue');
        $supplier = $this->postJson(route('partners.suppliers.store'), $supplierPayload)->assertCreated()->json('data.id');
        $this->getJson(route('catalog.api.resources.index', ['resource' => 'units']))->assertOk()
            ->assertJsonPath('data.0.id', $unit);
        $product = $this->postJson($catalogUrl, $article)->assertCreated()->assertJsonPath('sku', 'ACHAT-PC')->json('id');
        $this->postJson($catalogUrl, $article)->assertUnprocessable()->assertJsonValidationErrors('sku');

        $order = [
            'supplier_id' => $supplier,
            'currency' => 'XAF',
            'lines' => [['product_id' => $product, 'ordered_qty' => '4', 'negotiated_unit_price' => '3.25', 'tax_rate' => '19.25']],
        ];
        $this->from($orderForm)->post(route('purchase.orders.store'), array_replace_recursive($order, [
            'lines' => [['ordered_qty' => '-1']],
        ]))->assertRedirect($orderForm)->assertSessionHasErrors('purchase');
        $this->get($orderForm)->assertOk()
            ->assertSee('value="'.$product.'" selected', false)
            ->assertSee('value="3.25"', false)->assertSee('value="19.25"', false);

        $this->postJson('/api/v1/purchase/orders', $order)->assertCreated()
            ->assertJsonPath('data.lines.0.product_id', $product);
    }
}
