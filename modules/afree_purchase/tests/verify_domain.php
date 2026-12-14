<?php

declare(strict_types=1);

use Afree\Purchase\Application\PurchaseOrderUseCase;
use Afree\Purchase\Contracts\Dto\ProductRecord;
use Afree\Purchase\Contracts\Dto\SupplierRecord;
use Afree\Purchase\Domain\Approval\ApprovalRule;
use Afree\Purchase\Domain\Enums\PurchaseOrderStatus;
use Afree\Purchase\Domain\Exceptions\PurchaseDomainException;
use Afree\Purchase\Domain\Services\PurchaseOrderTotalsCalculator;
use Afree\Purchase\Domain\Services\PurchaseOrderWorkflowService;
use Afree\Purchase\Domain\Services\PurchaseReceiptService;
use Afree\Purchase\Infrastructure\Fakes\FakeProductQuery;
use Afree\Purchase\Infrastructure\Fakes\FakeStockReceiver;
use Afree\Purchase\Infrastructure\Fakes\FakeSupplierQuery;

spl_autoload_register(static function (string $class): void {
    $prefix = 'Afree\\Purchase\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $relative = str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    $file = dirname(__DIR__) . '/src/' . $relative;
    if (is_file($file)) {
        require_once $file;
    }
});

function assertTrue(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

function assertThrowsDomainException(callable $fn, string $message): void
{
    try {
        $fn();
    } catch (PurchaseDomainException) {
        return;
    }

    fwrite(STDERR, "FAIL (expected PurchaseDomainException): {$message}\n");
    exit(1);
}

$orgId = 'org-cm-001';
$creatorId = 'user-buyer-1';
$approverId = 'user-manager-2';

$suppliers = new FakeSupplierQuery();
$suppliers->seed($orgId, new SupplierRecord('sup-active', 'Fournisseur Actif SA', false, 'XAF'));
$suppliers->seed($orgId, new SupplierRecord('sup-archived', 'Fournisseur Archivé SARL', true, 'XAF'));

$products = new FakeProductQuery();
// Prix catalogue de référence = 9999.00, mais la commande conserve le prix négocié = 1250.50
$products->seed($orgId, new ProductRecord('prod-1', 'SKU-01', 'Routeur Pro', 'goods', 'unit', '9999.00'));

$stockReceiver = new FakeStockReceiver();
$totalsCalc = new PurchaseOrderTotalsCalculator();
$workflow = new PurchaseOrderWorkflowService($suppliers);
$receiptSvc = new PurchaseReceiptService($stockReceiver, $totalsCalc);
$useCase = new PurchaseOrderUseCase($products, $totalsCalc, $workflow, $receiptSvc);

$rules = [
    new ApprovalRule('rule-1', $orgId, 'Standard', '0.00', '50000.00', 'XAF', 1, true),
    new ApprovalRule('rule-2', $orgId, 'Direction', '50000.01', null, 'XAF', 2, true),
];

// 1. Brouillon, calcul sans float et conservation du prix négocié
$draft = $useCase->prepareDraftOrder(
    $orgId,
    'sup-active',
    $creatorId,
    ['purchase.order.create'],
    [
        [
            'line_id' => 'line-1',
            'product_id' => 'prod-1',
            'ordered_quantity' => '3',
            'negotiated_unit_price' => '1250.50',
        ],
    ],
    $rules,
    'XAF',
    2,
);
assertTrue($draft['status'] === PurchaseOrderStatus::Draft, 'Initial status must be Draft');
assertTrue($draft['totals']['grand_total'] === '3751.50', '3 * 1250.50 must equal 3751.50');
assertTrue($draft['lines'][0]['negotiated_unit_price'] === '1250.50', 'Negotiated price must be preserved');

// 2. Fournisseur archivé interdit à la création mais visible sur commande existante
assertThrowsDomainException(
    static fn () => $useCase->prepareDraftOrder($orgId, 'sup-archived', $creatorId, ['purchase.order.create'], []),
    'Archived supplier must be rejected on new order'
);
$archivedSupplier = $useCase->inspectOrderSupplier($orgId, 'sup-archived', ['purchase.order.read']);
assertTrue($archivedSupplier !== null && $archivedSupplier->isArchived === true, 'Archived supplier must remain readable on existing order');

// 3. Soumission et blocage de l'auto-approbation
$submitted = $useCase->changeStatus($orgId, PurchaseOrderStatus::Draft, PurchaseOrderStatus::Submitted, $creatorId, $creatorId, ['purchase.order.submit']);
assertTrue($submitted === PurchaseOrderStatus::Submitted, 'Order should move to Submitted');

assertThrowsDomainException(
    static fn () => $useCase->changeStatus($orgId, PurchaseOrderStatus::Submitted, PurchaseOrderStatus::Approved, $creatorId, $creatorId, ['purchase.order.approve']),
    'Creator cannot approve their own order'
);

$approved = $useCase->changeStatus($orgId, PurchaseOrderStatus::Submitted, PurchaseOrderStatus::Approved, $approverId, $creatorId, ['purchase.order.approve']);
assertTrue($approved === PurchaseOrderStatus::Approved, 'Distinct approver should approve order');

// 4. Réception partielle puis réception complète (clôture automatique à reste = 0)
$partial = $useCase->receiveGoods(
    $orgId,
    $approved,
    $draft['lines'],
    [
        [
            'line_id' => 'line-1',
            'warehouse_id' => 'wh-main',
            'quantity' => '1',
            'receipt_reference' => 'REC-001',
            'idempotency_key' => 'idem-rec-001',
        ],
    ],
    ['purchase.receipt.create'],
    'batch-001',
);
assertTrue($partial['order_status'] === PurchaseOrderStatus::PartiallyReceived, 'Partial receipt must set PartiallyReceived');
assertTrue($partial['totals']['lines'][0]['remaining_quantity'] === '2.000000', 'Remaining quantity must be 2.000000');

// Rejeu idempotent
$replay = $useCase->receiveGoods(
    $orgId,
    $partial['order_status'],
    $partial['updated_lines'],
    [
        [
            'line_id' => 'line-1',
            'warehouse_id' => 'wh-main',
            'quantity' => '1',
            'receipt_reference' => 'REC-001',
            'idempotency_key' => 'idem-rec-001',
        ],
    ],
    ['purchase.receipt.create'],
    'batch-001',
    [
        'batch-001' => [
            'status' => $partial['order_status']->value,
            'updated_lines' => $partial['updated_lines'],
            'movement_references' => $partial['movement_references'],
        ],
    ],
);
assertTrue($replay['idempotent_replay'] === true, 'Replay with same batch key must be marked idempotent');

// Dépassement refusé
assertThrowsDomainException(
    static fn () => $useCase->receiveGoods(
        $orgId,
        $partial['order_status'],
        $partial['updated_lines'],
        [
            [
                'line_id' => 'line-1',
                'warehouse_id' => 'wh-main',
                'quantity' => '3',
                'receipt_reference' => 'REC-OVER',
                'idempotency_key' => 'idem-rec-over',
            ],
        ],
        ['purchase.receipt.create'],
        'batch-over',
    ),
    'Over-receipt must be rejected'
);

// Rollback déclenché si StockReceiver refuse
$rollbackTriggered = false;
$stockReceiver->rejectNextKey($orgId, 'idem-rec-reject');
assertThrowsDomainException(
    static fn () => $useCase->receiveGoods(
        $orgId,
        $partial['order_status'],
        $partial['updated_lines'],
        [
            [
                'line_id' => 'line-1',
                'warehouse_id' => 'wh-main',
                'quantity' => '1',
                'receipt_reference' => 'REC-REJ',
                'idempotency_key' => 'idem-rec-reject',
            ],
        ],
        ['purchase.receipt.create'],
        'batch-reject',
        [],
        static function () use (&$rollbackTriggered): void {
            $rollbackTriggered = true;
        },
    ),
    'Rejected stock movement must throw'
);
assertTrue($rollbackTriggered === true, 'Rollback callback must run when stock rejects receipt');

// Réception du reliquat restant (2) -> clôture automatique
$final = $useCase->receiveGoods(
    $orgId,
    $partial['order_status'],
    $partial['updated_lines'],
    [
        [
            'line_id' => 'line-1',
            'warehouse_id' => 'wh-main',
            'quantity' => '2',
            'receipt_reference' => 'REC-002',
            'idempotency_key' => 'idem-rec-002',
        ],
    ],
    ['purchase.receipt.create'],
    'batch-002',
);
assertTrue($final['totals']['lines'][0]['remaining_quantity'] === '0.000000', 'Remaining must reach zero');
assertTrue($final['order_status'] === PurchaseOrderStatus::Closed, 'Order must auto-close when remaining is zero');

echo "ALL AFREE_PURCHASE DOMAIN CHECKS PASSED.\n";