<?php

declare(strict_types=1);

namespace Afree\Purchase\Infrastructure\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class PurchaseReceipt extends Model
{
    use HasUuids;

    protected $table = 'purchase_receipts';

    protected $fillable = [
        'organization_id',
        'purchase_order_id',
        'reference',
        'warehouse_id',
        'idempotency_key',
        'status',
        'received_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'created_by' => 'integer',
            'received_at' => 'datetime',
        ];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseReceiptLine::class, 'purchase_receipt_id');
    }
}
