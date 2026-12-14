<?php

declare(strict_types=1);

namespace Afree\Inventory\Infrastructure\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class StockAdjustmentLine extends Model
{
    use HasUuids;

    protected $table = 'inventory_adjustment_lines';

    protected $fillable = [
        'organization_id', 'adjustment_id', 'product_id', 'expected_qty', 'counted_qty',
        'difference_qty', 'reason', 'movement_id', 'created_by', 'updated_by',
    ];

    public function adjustment(): BelongsTo
    {
        return $this->belongsTo(StockAdjustment::class, 'adjustment_id');
    }
}