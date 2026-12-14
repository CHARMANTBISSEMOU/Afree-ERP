<?php

declare(strict_types=1);

use Afree\Purchase\Application\PurchaseInputValidator;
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

function assertThrows(string $exceptionClass, callable $fn, string $message): void
{
    try {
        $fn();
    } catch (Throwable $e) {
        if ($e instanceof $exceptionClass) {
            return;
        }

        fwrite(STDERR, "FAIL (wrong exception " . $e::class . "): {$message}\n");
        exit(1);
    }

    fwrite(STDERR, "FAIL (expected {$exceptionClass}): {$message}\n");
    exit(1);
}

$orgId = 'org-cm-001';
$creatorId = 'user-buyer-1';
$approverId = 'user-manager-2';

$validator = new PurchaseInputValidator();

// 0. Validation des payloads d'entrée (PurchaseInputValidator)
$validDraftPayload = $validator->validateDraftOrderPayload([
    'supplier_id' => ' sup-active ',
    'currency' => 'xaf',
    'lines' => [
        [
            'line_id' => 'line-1',
            'product_id' => 'prod-1',
            'unit' => 'unit',
            'ordered_quantity' => '3',
            'received_quantity' => '0',
            'negotiated_unit_price' => '1250.50',
            'discount_amount' => '0.00',
            'tax_amount' => '0.00',
        ],
    ],
]);
assertTrue($validDraftPayload['supplier_id'] === 'sup-active', 'Validator should trim supplier_id');
assertTrue($validDraftPayload['currency'] === 'XAF', 'Validator should normalize currency to uppercase ISO code');
assertTrue($validDraftPayload['lines'][0]['ordered_quantity'] === '3.000000', 'Validator should scale quantity to 6 decimals');

assertThrows(
    InvalidArgumentException::class,
    static fn () => $validator->validateDraftOrderPayload([
        'supplier_id' => 'sup-active',
        'lines' => [
            [
                'line_id' => 'line-1',
                'product_id' => 'prod-1',
                'ordered_quantity' => '0',
                'negotiated_unit_price' => '100.00',
            ],
        ],
    ]),
    'Zero ordered_quantity must be rejected'
);

assertThrows(
    InvalidArgumentException::class,
    static fn () => $validator->validateDraftOrderPayload([
        'supplier_id' => 'sup-active',
        'lines' => [
            [
                'line_id' => 'line-1',
                'product_id' => 'prod-1',
                'ordered_quantity' => '2',
                'received_quantity' => '3',
                'negotiated_unit_price' => '100.00',
            ],
        ],
    ]),
    'received_quantity greater than ordered_quantity must be rejected'
);

assertThrows(
    InvalidArgumentException::class,
    static fn () => $validator->validateDraftOrderPayload([
        'supplier_id' => 'sup-active',
        'lines' => [
            [
                'line_id' => 'line-1',
                'product_id' => 'prod-1',
                'ordered_quantity' => '2',
                'negotiated_unit_price' => '-10.00',
            ],
        ],
    ]),
    'Negative negotiated_unit_price must be rejected'
);

assertThrows(
    InvalidArgumentException::class,
    static fn () => $validator->validateReceiptPayload([
        'batch_idempotency_key' => 'batch-1',
        'receipts' => [
            [
                'line_id' => 'line-1',
                'warehouse_id' => 'wh-1',
                'quantity' => '1',
                'receipt_reference' => 'REC-1',
                'idempotency_key' => '',
            ],
        ],
    ]),
    'Empty receipt item idempotency_key must be rejected'
);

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
    $validDraftPayload['supplier_id'],
    $creatorId,
    ['purchase.order.create'],
    $validDraftPayload['lines'],
    $rules,
    $validDraftPayload['currency'],
    2,
);
assertTrue($draft['status'] === PurchaseOrderStatus::Draft, 'Initial status must be Draft');
assertTrue($draft['totals']['grand_total'] === '3751.50', '3 * 1250.50 must equal 3751.50');
assertTrue($draft['lines'][0]['negotiated_unit_price'] === '1250.50', 'Negotiated price must be preserved');

// 2. Fournisseur archivé interdit à la création mais visible sur commande existante
assertThrows(
    PurchaseDomainException::class,
    static fn () => $useCase->prepareDraftOrder($orgId, 'sup-archived', $creatorId, ['purchase.order.create'], []),
    'Archived supplier must be rejected on new order'
);
$archivedSupplier = $useCase->inspectOrderSupplier($orgId, 'sup-archived', ['purchase.order.read']);
assertTrue($archivedSupplier !== null && $archivedSupplier->isArchived === true, 'Archived supplier must remain readable on existing order');

// 3. Permissions manquantes et transitions interdites
assertThrows(
    PurchaseDomainException::class,
    static fn () => $useCase->changeStatus($orgId, PurchaseOrderStatus::Draft, PurchaseOrderStatus::Submitted, $creatorId, $creatorId, []),
    'Missing purchase.order.submit permission must throw PurchaseDomainException'
);

assertThrows(
    PurchaseDomainException::class,
    static fn () => $useCase->changeStatus($orgId, PurchaseOrderStatus::Draft, PurchaseOrderStatus::Approved, $approverId, $creatorId, ['purchase.order.approve']),
    'Direct transition from Draft to Approved must be forbidden'
);

// Soumission et blocage de l'auto-approbation
$submitted = $useCase->changeStatus($orgId, PurchaseOrderStatus::Draft, PurchaseOrderStatus::Submitted, $creatorId, $creatorId, ['purchase.order.submit']);
assertTrue($submitted === PurchaseOrderStatus::Submitted, 'Order should move to Submitted');

assertThrows(
    PurchaseDomainException::class,
    static fn () => $useCase->changeStatus($orgId, PurchaseOrderStatus::Submitted, PurchaseOrderStatus::Approved, $creatorId, $creatorId, ['purchase.order.approve']),
    'Creator cannot approve their own order'
);

assertThrows(
    PurchaseDomainException::class,
    static fn () => $useCase->changeStatus($orgId, PurchaseOrderStatus::Submitted, PurchaseOrderStatus::Approved, $approverId, $creatorId, []),
    'Missing purchase.order.approve permission must throw PurchaseDomainException'
);

$approved = $useCase->changeStatus($orgId, PurchaseOrderStatus::Submitted, PurchaseOrderStatus::Approved, $approverId, $creatorId, ['purchase.order.approve']);
assertTrue($approved === PurchaseOrderStatus::Approved, 'Distinct approver should approve order');

assertThrows(
    PurchaseDomainException::class,
    static fn () => $useCase->changeStatus($orgId, PurchaseOrderStatus::Approved, PurchaseOrderStatus::Draft, $approverId, $creatorId, ['purchase.order.create']),
    'Transition from Approved back to Draft must be forbidden'
);

// 4. Réception partielle puis réception complète (clôture automatique à reste = 0)
assertThrows(
    PurchaseDomainException::class,
    static fn () => $useCase->receiveGoods(
        $orgId,
        $approved,
        $draft['lines'],
        [
            [
                'line_id' => 'line-1',
                'warehouse_id' => 'wh-main',
                'quantity' => '1',
                'receipt_reference' => 'REC-NO-PERM',
                'idempotency_key' => 'idem-no-perm',
            ],
        ],
        [],
        'batch-no-perm',
    ),
    'Missing purchase.receipt.create permission must throw PurchaseDomainException'
);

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
assertThrows(
    PurchaseDomainException::class,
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
assertThrows(
    PurchaseDomainException::class,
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

// Commande clôturée : ni réception supplémentaire ni transition vers brouillon/annulée
assertThrows(
    PurchaseDomainException::class,
    static fn () => $useCase->receiveGoods(
        $orgId,
        $final['order_status'],
        $final['updated_lines'],
        [
            [
                'line_id' => 'line-1',
                'warehouse_id' => 'wh-main',
                'quantity' => '1',
                'receipt_reference' => 'REC-AFTER-CLOSE',
                'idempotency_key' => 'idem-after-close',
            ],
        ],
        ['purchase.receipt.create'],
        'batch-after-close',
    ),
    'Closed order must reject further receipts'
);

assertThrows(
    PurchaseDomainException::class,
    static fn () => $useCase->changeStatus($orgId, PurchaseOrderStatus::Closed, PurchaseOrderStatus::Cancelled, $approverId, $creatorId, ['purchase.order.cancel']),
    'Closed order cannot transition to Cancelled'
);

echo "ALL AFREE_PURCHASE DOMAIN CHECKS PASSED.\n";