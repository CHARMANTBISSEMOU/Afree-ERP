<?php

declare(strict_types=1);

namespace Afree\Purchase\Infrastructure\Models;

use Afree\Purchase\Domain\PurchaseOrderStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

final class PurchaseOrder extends Model
{
    use HasUuids;

    protected $table = 'purchase_orders';

    protected $fillable = [
        'organization_id',
        'reference',
        'csv_import_key',
        'supplier_id',
        'supplier_name_snapshot',
        'status',
        'currency',
        'expected_delivery_date',
        'payment_term_id',
        'payment_term_days',
        'total_excl_tax',
        'total_tax',
        'total_incl_tax',
        'approval_threshold_snapshot',
        'required_approvals',
        'submitted_at',
        'approved_by',
        'approved_at',
        'cancelled_at',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'status' => PurchaseOrderStatus::class,
            'required_approvals' => 'integer',
            'expected_delivery_date' => 'date',
            'payment_term_days' => 'integer',
            'approved_by' => 'integer',
            'created_by' => 'integer',
            'updated_by' => 'integer',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /**
     * @param Builder<self> $query
     * @return Builder<self>
     */
    public function scopeReceivableFor(Builder $query, string $organizationId): Builder
    {
        return $query->where('organization_id', $organizationId)
            ->whereIn('status', [PurchaseOrderStatus::Open->value, PurchaseOrderStatus::PartiallyReceived->value]);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseOrderLine::class, 'purchase_order_id')->orderBy('line_number');
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(PurchaseOrderApproval::class, 'purchase_order_id')->orderBy('approved_at');
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(PurchaseOrderStatusHistory::class, 'purchase_order_id')->orderBy('created_at');
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(PurchaseReceipt::class, 'purchase_order_id')->orderBy('received_at');
    }

    protected static function booted(): void
    {
        self::updating(function (self $order): void {
            $raw = $order->getRawOriginal('status');
            if (is_string($raw) && in_array($raw, [PurchaseOrderStatus::Received->value, PurchaseOrderStatus::Cancelled->value], true)) {
                throw new LogicException('Une commande reçue ou annulée est figée.');
            }
        });

        self::deleting(function (): void {
            throw new LogicException('Une commande fournisseur ne se supprime pas : annulez-la.');
        });
    }
}
