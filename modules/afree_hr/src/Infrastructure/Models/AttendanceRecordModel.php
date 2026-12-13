<?php

declare(strict_types=1);

namespace Afree\Hr\Infrastructure\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

final class AttendanceRecordModel extends Model
{
    use HasUuids;

    protected $table = 'hr_attendance_records';

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'work_on' => 'date',
            'check_in_at' => 'datetime',
            'check_out_at' => 'datetime',
        ];
    }
}
