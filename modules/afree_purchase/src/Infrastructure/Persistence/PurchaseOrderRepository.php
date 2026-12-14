<?php

declare(strict_types=1);

namespace Afree\Purchase\Infrastructure\Persistence;

use Afree\Purchase\Domain\Exceptions\PurchaseDomainException;
use Illuminate\Database\ConnectionInterface;
use stdClass;

final class PurchaseOrderRepository
{
    public function __construct(
        private readonly ConnectionInterface ,
    ) {}

    public function findOrderById(string , string ): ?stdClass
    {
        ->assertOrganizationId();

        return ->db->table('purchase_orders')
            ->where('organization_id', )
            ->where('id', )
            ->first();
    }

    /**
     * @return list<stdClass>
     */
    public function listOrders(string , ?string  = null, ?string  = null): array
    {
        ->assertOrganizationId();

         = ->db->table('purchase_orders')
            ->where('organization_id', )
            ->orderByDesc('created_at');

        if ( !== null && trim() !== '') {
            ->where('status', );
        }

        if ( !== null && trim() !== '') {
            ->where('supplier_id', );
        }

        return array_values(->get()->all());
    }

    /**
     * @return list<stdClass>
     */
    public function listOrderLines(string , string ): array
    {
        ->assertOrganizationId();

        return array_values(
            ->db->table('purchase_order_lines')
                ->where('organization_id', )
                ->where('purchase_order_id', )
                ->orderBy('id')
                ->get()
                ->all()
        );
    }

    /**
     * @return list<stdClass>
     */
    public function listActiveApprovalRules(string , ?string  = null): array
    {
        ->assertOrganizationId();

         = ->db->table('purchase_approval_rules')
            ->where('organization_id', )
            ->where('is_active', true)
            ->orderBy('min_amount');

        if ( !== null && trim() !== '') {
            ->where('currency', strtoupper(trim()));
        }

        return array_values(->get()->all());
    }

    public function findReceiptByIdempotencyKey(string , string ): ?stdClass
    {
        ->assertOrganizationId();

        return ->db->table('purchase_receipts')
            ->where('organization_id', )
            ->where('idempotency_key', )
            ->first();
    }

    private function assertOrganizationId(string ): void
    {
        if (trim() === '') {
            throw new PurchaseDomainException('Server-derived organization_id is required.');
        }
    }
}