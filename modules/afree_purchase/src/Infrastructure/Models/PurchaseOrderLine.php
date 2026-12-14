<?php

declare(strict_types=1);

namespace Afree\Purchase\Infrastructure\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class PurchaseOrderLine extends Model
{
    use HasUuids;

    protected $table = 'purchase_order_lines';

    protected $fillable = [
        'organization_id',
        'purchase_order_id',
        'line_number',
        'product_id',
        'product_sku_snapshot',
        'product_name_snapshot',
        'unit_code',
        'ordered_qty',
        'received_qty',
        'remaining_qty',
        'negotiated_unit_price',
        'tax_rate',
        'line_total_excl_tax',
        'line_total_incl_tax',
    ];

    protected function casts(): array
    {
        return [
            'line_number' => 'integer',
        ];
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id');
    }
}
