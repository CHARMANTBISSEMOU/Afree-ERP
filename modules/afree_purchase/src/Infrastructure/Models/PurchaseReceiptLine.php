<?php

declare(strict_types=1);

namespace Afree\Purchase\Infrastructure\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

final class PurchaseReceiptLine extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'purchase_receipt_lines';

    protected $fillable = [
        'organization_id',
        'purchase_receipt_id',
        'purchase_order_line_id',
        'product_id',
        'warehouse_id',
        'unit_code',
        'quantity',
        'receipt_line_reference',
        'stock_movement_reference',
        'created_at',
    ];
}
