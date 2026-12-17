<?php

declare(strict_types=1);

namespace Afree\Partners\Application\Partner;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Base\Tenancy\OrganizationContext;
use Afree\Billing\Contracts\Dto\InvoiceSummary;
use Afree\Billing\Contracts\Services\InvoiceQuery;
use Afree\Purchase\Contracts\Services\SupplierOrderHistory;
use Afree\Sales\Contracts\Services\CustomerOrderHistory;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Route;

final readonly class PartnerHistory
{
    private const LIMIT = 10;

    public function __construct(private ModuleLifecycle $modules, private OrganizationContext $access) {}

    public function forRecord(int $userId, string $org, string $partnerId, bool $customer, bool $supplier): array
    {
        $sections = [];
        if (! $customer && ! $supplier) {
            return $sections;
        }

        $active = $this->modules->activeModuleIds($org);
        $granted = $this->access->permissionSet($userId, $org);
        if ($customer) {
            $sections['sales_orders'] = $this->section(
                $active, $granted, 'afree_sales', 'sales.order.read', 'sales.orders.show', CustomerOrderHistory::class,
                fn (CustomerOrderHistory $source) => $source->listForCustomer($org, $partnerId, self::LIMIT),
                fn (CustomerOrderHistory $source): int => $source->countForCustomer($org, $partnerId),
            );
            $sections['invoices'] = $this->section(
                $active, $granted, 'afree_billing', 'billing.invoice.read', 'billing.invoices.show', InvoiceQuery::class,
                fn (InvoiceQuery $source) => array_map(static fn (InvoiceSummary $invoice): array => [
                    'id' => $invoice->id,
                    'reference' => $invoice->number,
                    'status' => $invoice->status,
                    'date' => $invoice->issueDate,
                    'total' => (string) $invoice->totalAmount,
                    'currency' => $invoice->currency,
                ], $source->listForCustomer($org, $partnerId, self::LIMIT)),
                fn (InvoiceQuery $source): int => $source->countForCustomer($org, $partnerId),
            );
        }
        if ($supplier) {
            $sections['purchase_orders'] = $this->section(
                $active, $granted, 'afree_purchase', 'purchase.order.read', 'purchase.orders.show', SupplierOrderHistory::class,
                fn (SupplierOrderHistory $source) => $source->listForSupplier($org, $partnerId, self::LIMIT),
                fn (SupplierOrderHistory $source): int => $source->countForSupplier($org, $partnerId),
            );
        }

        return $sections;
    }

    /** Retourne null lorsque l’utilisateur ou l’installation ne permet pas la lecture, pas un faux historique vide. */
    private function section(array $active, array $granted, string $module, string $right, string $route, string $contract, callable $latest, callable $count): ?array
    {
        $canOpenModule = isset($granted[ModuleLifecycle::permission($module)])
            || ($module === 'afree_purchase' && isset($granted[ModuleLifecycle::permission('afree_purchases')]));
        if (! $canOpenModule
            || ! isset($granted[$right])
            || ! in_array($module, $active, true)
            || ! Route::has($route)
            || ! app()->bound($contract)) {
            return null;
        }

        try {
            $source = app($contract);
            $rows = $latest($source);
            $total = $rows === null ? null : $count($source);
        } catch (QueryException $exception) {
            // A module can be active before its migrations have been applied.
            $state = $exception->errorInfo[0] ?? null;
            if ($state === '42P01' || ($state === 'HY000' && str_contains($exception->errorInfo[2] ?? '', 'no such table'))) {
                return null;
            }
            throw $exception;
        }

        return $rows === null ? null : [
            'count' => $total,
            'rows' => array_map(static fn (array $row): array => $row + [
                'url' => route($route, $row['id']),
            ], $rows),
        ];
    }
}
