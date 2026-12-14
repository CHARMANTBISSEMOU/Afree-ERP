<?php

declare(strict_types=1);

namespace Afree\Purchase\Domain\Services;

use Afree\Purchase\Contracts\Dto\SupplierRecord;
use Afree\Purchase\Contracts\Services\SupplierQuery;
use Afree\Purchase\Domain\Approval\ApprovalRule;
use Afree\Purchase\Domain\Enums\PurchaseOrderStatus;
use Afree\Purchase\Domain\Exceptions\PurchaseDomainException;

final class PurchaseOrderWorkflowService
{
    public function __construct(
        private readonly SupplierQuery ,
    ) {}

    /**
     * @param list<string> 
     */
    public function assertPermission(array , string ): void
    {
        if (!in_array(, , true)) {
            throw PurchaseDomainException::unauthorized();
        }
    }

    /**
     * @param list<string> 
     */
    public function resolveSupplierForNewOrder(
        string ,
        string ,
        array ,
    ): SupplierRecord {
        ->assertPermission(, 'purchase.order.create');

         = ->supplierQuery->findById(, );
        if ( === null) {
            throw PurchaseDomainException::supplierNotFound();
        }

        if (->isArchived) {
            throw PurchaseDomainException::archivedSupplierForbidden();
        }

        return ;
    }

    /**
     * @param list<string> 
     */
    public function resolveSupplierForExistingOrder(
        string ,
        string ,
        array ,
    ): ?SupplierRecord {
        ->assertPermission(, 'purchase.order.read');

         = ->supplierQuery->search(, , true);
        foreach ( as ) {
            if (->id === ) {
                return ;
            }
        }

        return ->supplierQuery->findById(, );
    }

    /**
     * @param list<ApprovalRule> 
     */
    public function requiredApprovalsFor(string , string , string , array , int  = 2): int
    {
         = 1;

        foreach ( as ) {
            if (->organizationId !== ) {
                continue;
            }

            if (->appliesTo(, , )) {
                 = max(, ->requiredApprovals);
            }
        }

        return ;
    }

    /**
     * @param list<string> 
     */
    public function transition(
        PurchaseOrderStatus ,
        PurchaseOrderStatus ,
        string ,
        string ,
        array ,
    ): PurchaseOrderStatus {
        if (!->canTransitionTo()) {
            throw PurchaseDomainException::invalidTransition(->value, ->value);
        }

         = match () {
            PurchaseOrderStatus::Submitted => 'purchase.order.submit',
            PurchaseOrderStatus::Approved => 'purchase.order.approve',
            PurchaseOrderStatus::Cancelled => 'purchase.order.cancel',
            PurchaseOrderStatus::Open,
            PurchaseOrderStatus::PartiallyReceived,
            PurchaseOrderStatus::Received,
            PurchaseOrderStatus::Closed => 'purchase.receipt.create',
            PurchaseOrderStatus::Draft => 'purchase.order.create',
        };

        ->assertPermission(, );

        if ( === PurchaseOrderStatus::Approved &&  === ) {
            throw PurchaseDomainException::selfApprovalForbidden();
        }

        return ;
    }
}