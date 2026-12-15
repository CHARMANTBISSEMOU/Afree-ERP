<?php

declare(strict_types=1);

namespace Afree\Purchase\Infrastructure\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

final class PurchaseQuoteRequest extends Model
{
    use HasUuids;

    protected $table = 'purchase_quote_requests';

    protected $fillable = [
        'organization_id', 'title', 'currency', 'suppliers', 'lines', 'offers',
        'selected_supplier_id', 'purchase_order_id', 'created_by',
    ];

    protected $casts = ['suppliers' => 'array', 'lines' => 'array', 'offers' => 'array'];
}
