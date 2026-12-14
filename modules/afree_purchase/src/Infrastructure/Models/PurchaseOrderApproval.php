<?php

declare(strict_types=1);

namespace Afree\Purchase\Infrastructure\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

final class PurchaseOrderApproval extends Model
{
    use HasUuids;

    protected $table = 'purchase_order_approvals';

    protected $fillable = [
        'organization_id',
        'purchase_order_id',
        'approver_id',
        'reason',
        'approved_at',
    ];

    protected function casts(): array
    {
        return [
            'approver_id' => 'integer',
            'approved_at' => 'datetime',
        ];
    }
}
