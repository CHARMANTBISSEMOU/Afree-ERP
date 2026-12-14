<?php

declare(strict_types=1);

namespace Afree\Purchase\Application;

use Afree\Purchase\Contracts\Dto\ProductRecord;
use Afree\Purchase\Contracts\Dto\SupplierRecord;
use Afree\Purchase\Contracts\Services\ProductQuery;
use Afree\Purchase\Domain\Approval\ApprovalRule;
use Afree\Purchase\Domain\Enums\PurchaseOrderStatus;
use Afree\Purchase\Domain\Exceptions\PurchaseDomainException;
use Afree\Purchase\Domain\Services\PurchaseOrderTotalsCalculator;
use Afree\Purchase\Domain\Services\PurchaseOrderWorkflowService;
use Afree\Purchase\Domain\Services\PurchaseReceiptService;
use InvalidArgumentException;

final class PurchaseOrderUseCase
{
    public function __construct(
        private readonly ProductQuery ,
        private readonly PurchaseOrderTotalsCalculator ,
        private readonly PurchaseOrderWorkflowService ,
        private readonly PurchaseReceiptService ,
    ) {}

    /**
     * @param list<string> 
     * @param list<array{
     *   line_id: string,
     *   product_id: string,
     *   unit?: ?string,
     *   ordered_quantity: string,
     *   received_quantity?: string,
     *   negotiated_unit_price: string,
     *   discount_amount?: string,
     *   tax_amount?: string
     * }> 
     * @param list<ApprovalRule> 
     * @return array{
     *   organization_id: string,
     *   supplier: SupplierRecord,
     *   creator_user_id: string,
     *   status: PurchaseOrderStatus,
     *   required_approvals: int,
     *   lines: list<array<string, mixed>>,
     *   totals: array<string, mixed>
     * }
     */
    public function prepareDraftOrder(
        string ,
        string ,
        string ,
        array ,
        array ,
        array  = [],
        string  = 'XAF',
        int  = 2,
    ): array {
        ->assertOrganizationId();

         = ->workflowService->resolveSupplierForNewOrder(
            ,
            ,
            ,
        );

         = [];
        foreach ( as ) {
            /** @var ?ProductRecord  */
             = ->productQuery->findById(, ['product_id']);
            if ( === null) {
                throw new InvalidArgumentException("Product {['product_id']} not found for organization {}.");
            }

            [] = [
                'line_id' => ['line_id'],
                'product_id' => ->id,
                'sku' => ->sku,
                'label' => ->label,
                'unit' => ['unit'] ?? ->unit,
                'ordered_quantity' => ['ordered_quantity'],
                'received_quantity' => ['received_quantity'] ?? '0',
                'negotiated_unit_price' => ['negotiated_unit_price'],
                'discount_amount' => ['discount_amount'] ?? '0',
                'tax_amount' => ['tax_amount'] ?? '0',
            ];
        }

         = ->totalsCalculator->calculate(, );

         = [];
        foreach ( as  => ) {
             = ['lines'][] ?? [];
            [] = array_merge(, );
        }

         = ->workflowService->requiredApprovalsFor(
            ,
            ['grand_total'],
            ,
            ,
            ,
        );

        return [
            'organization_id' => ,
            'supplier' => ,
            'creator_user_id' => ,
            'status' => PurchaseOrderStatus::Draft,
            'required_approvals' => ,
            'lines' => ,
            'totals' => ,
        ];
    }

    /**
     * @param list<string> 
     */
    public function inspectOrderSupplier(
        string ,
        string ,
        array ,
    ): ?SupplierRecord {
        ->assertOrganizationId();

        return ->workflowService->resolveSupplierForExistingOrder(
            ,
            ,
            ,
        );
    }

    /**
     * @param list<string> 
     */
    public function changeStatus(
        string ,
        PurchaseOrderStatus ,
        PurchaseOrderStatus ,
        string ,
        string ,
        array ,
    ): PurchaseOrderStatus {
        ->assertOrganizationId();

        return ->workflowService->transition(
            ,
            ,
            ,
            ,
            ,
        );
    }

    /**
     * @param list<string> 
     * @param list<array{
     *   line_id: string,
     *   product_id: string,
     *   unit: string,
     *   ordered_quantity: string,
     *   received_quantity: string,
     *   negotiated_unit_price: string,
     *   discount_amount?: string,
     *   tax_amount?: string
     * }> 
     * @param list<array{
     *   line_id: string,
     *   warehouse_id: string,
     *   quantity: string,
     *   receipt_reference: string,
     *   idempotency_key: string
     * }> 
     * @param array<string, array{
     *   status: string,
     *   updated_lines: list<array<string, mixed>>,
     *   movement_references: list<string>
     * }> 
     * @return array{
     *   idempotent_replay: bool,
     *   order_status: PurchaseOrderStatus,
     *   updated_lines: list<array<string, mixed>>,
     *   totals: array<string, mixed>,
     *   movement_references: list<string>
     * }
     */
    public function receiveGoods(
        string ,
        PurchaseOrderStatus ,
        array ,
        array ,
        array ,
        string ,
        array  = [],
        ?callable  = null,
        int  = 2,
    ): array {
        ->assertOrganizationId();

        if (trim() === '') {
            throw new InvalidArgumentException('Batch idempotency key must not be empty.');
        }

        return ->receiptService->processReceipt(
            ,
            ,
            ,
            ,
            ,
            ,
            ,
            ,
            ,
        );
    }

    private function assertOrganizationId(string ): void
    {
        if (trim() === '') {
            throw new PurchaseDomainException('Server-derived organization_id is required.');
        }
    }
}