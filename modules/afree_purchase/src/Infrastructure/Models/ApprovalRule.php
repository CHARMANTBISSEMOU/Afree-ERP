<?php

declare(strict_types=1);

namespace Afree\Purchase\Infrastructure\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

final class ApprovalRule extends Model
{
    use HasUuids;

    protected $table = 'purchase_approval_rules';

    protected $fillable = [
        'organization_id',
        'name',
        'min_amount',
        'max_amount',
        'currency',
        'required_approvals',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'required_approvals' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
