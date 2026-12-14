<?php

declare(strict_types=1);

namespace Afree\Purchase\Infrastructure\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

final class PurchaseOrderStatusHistory extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'purchase_order_status_history';

    protected $fillable = [
        'organization_id',
        'purchase_order_id',
        'from_status',
        'to_status',
        'actor_id',
        'reason',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'actor_id' => 'integer',
            'created_at' => 'datetime',
        ];
    }
}
