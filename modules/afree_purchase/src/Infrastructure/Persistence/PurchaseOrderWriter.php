<?php

declare(strict_types=1);

namespace Afree\Purchase\Infrastructure\Persistence;

use Afree\Purchase\Domain\Enums\PurchaseOrderStatus;
use Afree\Purchase\Domain\Exceptions\PurchaseDomainException;
use Illuminate\Database\ConnectionInterface;
use Throwable;

final class PurchaseOrderWriter
{
    public function __construct(
        private readonly ConnectionInterface ,
    ) {}

    /**
     * @param array<string, mixed> 
     * @param list<array<string, mixed>> 
     * @throws Throwable
     */
    public function createDraftOrder(
        string ,
        string ,
        array ,
        array ,
    ): string {
        ->assertOrganizationId();

        /** @var string  */
         = ->db->transaction(function () use (
            ,
            ,
            ,
            
        ): string {
             = (string) ['id'];

             = array_merge(, [
                'organization_id' => ,
                'status' => PurchaseOrderStatus::Draft->value,
            ]);

            ->db->table('purchase_orders')->insert();

            foreach ( as ) {
                ->db->table('purchase_order_lines')->insert(array_merge(, [
                    'organization_id' => ,
                    'purchase_order_id' => ,
                ]));
            }

            ->db->table('purchase_order_history')->insert([
                'organization_id' => ,
                'purchase_order_id' => ,
                'actor_user_id' => ,
                'from_status' => null,
                'to_status' => PurchaseOrderStatus::Draft->value,
                'note' => 'Draft purchase order created.',
            ]);

            return ;
        });

        return ;
    }

    /**
     * @throws Throwable
     */
    public function recordStatusTransition(
        string ,
        string ,
        string ,
        PurchaseOrderStatus ,
        PurchaseOrderStatus ,
        ?string  = null,
    ): void {
        ->assertOrganizationId();

        ->db->transaction(function () use (
            ,
            ,
            ,
            ,
            ,
            
        ): void {
             = ->db->table('purchase_orders')
                ->where('organization_id', )
                ->where('id', )
                ->where('status', ->value)
                ->update([
                    'status' => ->value,
                ]);

            if ( === 0) {
                throw PurchaseDomainException::invalidTransition(->value, ->value);
            }

            ->db->table('purchase_order_history')->insert([
                'organization_id' => ,
                'purchase_order_id' => ,
                'actor_user_id' => ,
                'from_status' => ->value,
                'to_status' => ->value,
                'note' => ,
            ]);
        });
    }

    /**
     * @param array<string, mixed> 
     * @param list<array<string, mixed>> 
     * @param list<array{line_id: string, received_quantity: string, line_gross_total?: string, line_net_total?: string}> 
     * @throws Throwable
     */
    public function persistValidatedReceipt(
        string ,
        string ,
        string ,
        PurchaseOrderStatus ,
        PurchaseOrderStatus ,
        array ,
        array ,
        array ,
        string ,
    ): string {
        ->assertOrganizationId();

        /** @var string  */
         = ->db->transaction(function () use (
            ,
            ,
            ,
            ,
            ,
            ,
            ,
            ,
            
        ): string {
             = (string) ['id'];

            ->db->table('purchase_receipts')->insert(array_merge(, [
                'organization_id' => ,
                'purchase_order_id' => ,
            ]));

            foreach ( as ) {
                ->db->table('purchase_receipt_lines')->insert(array_merge(, [
                    'organization_id' => ,
                    'purchase_receipt_id' => ,
                ]));
            }

            foreach ( as ) {
                 = [
                    'received_quantity' => ['received_quantity'],
                ];
                if (isset(['line_gross_total'])) {
                    ['line_gross_total'] = ['line_gross_total'];
                }
                if (isset(['line_net_total'])) {
                    ['line_net_total'] = ['line_net_total'];
                }

                ->db->table('purchase_order_lines')
                    ->where('organization_id', )
                    ->where('purchase_order_id', )
                    ->where('id', ['line_id'])
                    ->update();
            }

            ->db->table('purchase_orders')
                ->where('organization_id', )
                ->where('id', )
                ->update([
                    'status' => ->value,
                    'grand_total' => ,
                ]);

            if ( !== ) {
                ->db->table('purchase_order_history')->insert([
                    'organization_id' => ,
                    'purchase_order_id' => ,
                    'actor_user_id' => ,
                    'from_status' => ->value,
                    'to_status' => ->value,
                    'note' => 'Receipt recorded: ' . ,
                ]);
            }

            return ;
        });

        return ;
    }

    private function assertOrganizationId(string ): void
    {
        if (trim() === '') {
            throw new PurchaseDomainException('Server-derived organization_id is required.');
        }
    }
}