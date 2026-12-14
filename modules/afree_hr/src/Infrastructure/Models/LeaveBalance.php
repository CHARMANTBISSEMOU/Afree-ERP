<?php

declare(strict_types=1);

namespace Afree\Hr\Infrastructure\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

final class LeaveBalance extends Model
{
    use HasUuids;

    protected $table = 'hr_leave_balances';
    protected $guarded = [];
    protected $casts = ['year' => 'integer', 'available_days' => 'integer', 'pending_days' => 'integer'];
}
