<?php

declare(strict_types=1);

namespace Afree\Hr\Infrastructure\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

final class LeaveType extends Model
{
    use HasUuids;

    protected $table = 'hr_leave_types';
    protected $guarded = [];
    protected $casts = ['is_paid' => 'boolean', 'requires_approval' => 'boolean'];
}
