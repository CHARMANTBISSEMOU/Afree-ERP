<?php

declare(strict_types=1);

namespace Afree\Hr\Infrastructure\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

final class AttendanceCorrectionModel extends Model
{
    use HasUuids;

    /** Trace en ajout seulement : pas de date de modification. */
    public const UPDATED_AT = null;

    protected $table = 'hr_attendance_corrections';

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'old_check_in_at' => 'datetime',
            'old_check_out_at' => 'datetime',
            'new_check_in_at' => 'datetime',
            'new_check_out_at' => 'datetime',
        ];
    }
}
