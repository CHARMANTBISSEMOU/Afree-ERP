<?php

declare(strict_types=1);

namespace Afree\Hr\Infrastructure\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

final class LeaveRequest extends Model
{
    use HasUuids;

    protected $table = 'hr_leave_requests';
    protected $guarded = [];
    protected $casts = ['starts_on' => 'date', 'ends_on' => 'date', 'days' => 'integer', 'decided_at' => 'datetime'];
}
