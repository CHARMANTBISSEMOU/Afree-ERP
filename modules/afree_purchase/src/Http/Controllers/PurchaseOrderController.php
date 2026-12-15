<?php

declare(strict_types=1);

namespace Afree\Purchase\Http\Controllers;

use Afree\Purchase\Application\PurchaseInputValidator;
use Afree\Purchase\Application\PurchaseOrderUseCase;
use Afree\Purchase\Domain\Enums\PurchaseOrderStatus;
use Afree\Purchase\Domain\Exceptions\PurchaseDomainException;
use Afree\Purchase\Infrastructure\Persistence\PurchaseOrderRepository;
use Afree\Purchase\Infrastructure\Persistence\PurchaseOrderWriter;
use Afree\Purchase\Presentation\PurchaseViewFormatter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

final class PurchaseOrderController
{
    public function __construct(
        private readonly PurchaseOrderRepository ,
        private readonly PurchaseOrderWriter ,
        private readonly PurchaseOrderUseCase ,
        private readonly PurchaseInputValidator ,
        private readonly PurchaseViewFormatter ,
    ) {}

    public function index(Request ): View
    {
         = ->resolveServerOrganizationId();
         = ->repository->listOrders();

         = array_map(
            static fn (object ): array => (array) ,
            
        );

        return view('afree_purchase::orders.index', [
            'formatter' => ->formatter,
            'orders' => ,
            'currency' => 'XAF',
        ]);
    }

    /**
     * @throws Throwable
     */
    public function store(Request ): RedirectResponse
    {
         = ->resolveServerOrganizationId();
         = ->resolveServerUserId();
         = ->resolveServerPermissions();

         = ->validator->validateDraftOrderPayload(->all());

         = ->useCase->prepareDraftOrder(
            ,
            ['supplier_id'],
            ,
            ,
            ['lines'],
            [],
            ['currency'],
        );

         = 'po-' . bin2hex(random_bytes(8));
         = [];
        foreach (['lines'] as ) {
            [] = [
                'id' => (string) ['line_id'],
                'product_id' => (string) ['product_id'],
                'unit' => ['unit'],
                'ordered_quantity' => (string) ['ordered_quantity'],
                'received_quantity' => (string) ['received_quantity'],
                'negotiated_unit_price' => (string) ['negotiated_unit_price'],
                'discount_amount' => (string) ['discount_amount'],
                'tax_amount' => (string) ['tax_amount'],
                'line_gross_total' => (string) (['line_gross_total'] ?? '0.00'),
                'line_net_total' => (string) (['line_net_total'] ?? '0.00'),
            ];
        }

        ->writer->createDraftOrder(
            ,
            ,
            [
                'id' => ,
                'supplier_id' => ['supplier_id'],
                'creator_user_id' => ,
                'currency' => ['currency'],
                'grand_total' => (string) ['totals']['grand_total'],
            ],
            ,
        );

        return redirect()->route('purchase.orders.index');
    }

    /**
     * @throws Throwable
     */
    public function storeReceipt(Request , string ): RedirectResponse
    {
         = ->resolveServerOrganizationId();
         = ->resolveServerUserId();
         = ->resolveServerPermissions();

         = ->repository->findOrderById(, );
        if ( === null) {
            throw new PurchaseDomainException("Order {} not found for current organization.");
        }

         = ->validator->validateReceiptPayload(->all());

         = ->repository->findReceiptByIdempotencyKey(
            ,
            ['batch_idempotency_key'],
        );
        if ( !== null) {
            return redirect()->route('purchase.orders.index');
        }

         = ->repository->listOrderLines(, );
         = array_map(static function (object ): array {
             = (array) ;
            ['line_id'] = (string) (['id'] ?? '');
            return ;
        }, );

         = PurchaseOrderStatus::from((string) ->status);

         = ->useCase->receiveGoods(
            ,
            ,
            ,
            ['receipts'],
            ,
            ['batch_idempotency_key'],
        );

         = 'rcp-' . bin2hex(random_bytes(8));
         = [];
        foreach (['receipts'] as  => ) {
            [] = [
                'id' =>  . '-l' . ( + 1),
                'purchase_order_line_id' => ['line_id'],
                'warehouse_id' => ['warehouse_id'],
                'quantity' => ['quantity'],
                'receipt_reference' => ['receipt_reference'],
                'idempotency_key' => ['idempotency_key'],
            ];
        }

         = [];
        foreach (['updated_lines'] as ) {
            [] = [
                'line_id' => (string) ['line_id'],
                'received_quantity' => (string) ['received_quantity'],
                'line_gross_total' => (string) (['line_gross_total'] ?? '0.00'),
                'line_net_total' => (string) (['line_net_total'] ?? '0.00'),
            ];
        }

        ->writer->persistValidatedReceipt(
            ,
            ,
            ,
            ,
            ['order_status'],
            [
                'id' => ,
                'idempotency_key' => ['batch_idempotency_key'],
                'status' => 'validated',
            ],
            ,
            ,
            (string) ['totals']['grand_total'],
        );

        return redirect()->route('purchase.orders.index');
    }

    private function resolveServerOrganizationId(Request ): string
    {
         = (string) (->attributes->get('organization_id')
            ?? ->user()?->organization_id
            ?? '');

        if (trim() === '') {
            throw new PurchaseDomainException('Server-derived organization_id is missing from request context.');
        }

        return trim();
    }

    private function resolveServerUserId(Request ): string
    {
         = (string) (->user()?->id ?? '');
        if (trim() === '') {
            throw new PurchaseDomainException('Authenticated user is required.');
        }

        return trim();
    }

    /**
     * @return list<string>
     */
    private function resolveServerPermissions(Request ): array
    {
         = ->attributes->get('permissions', []);

        return is_array() ? array_values(array_map('strval', )) : [];
    }
}