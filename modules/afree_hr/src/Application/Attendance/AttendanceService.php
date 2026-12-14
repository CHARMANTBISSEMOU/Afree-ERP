<?php

declare(strict_types=1);

namespace Afree\Hr\Application\Attendance;

use Afree\Hr\Domain\Attendance\AttendanceException;
use Afree\Hr\Domain\Attendance\AttendanceRecord;
use Afree\Hr\Infrastructure\Models\AttendanceCorrectionModel;
use Afree\Hr\Infrastructure\Models\AttendanceRecordModel;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

final class AttendanceService
{
    /** Fuseau d'affichage et de découpage des journées (config/hr.php, Douala par défaut). */
    public function timezone(): DateTimeZone
    {
        return new DateTimeZone((string) config('hr.timezone', 'Africa/Douala'));
    }

    public function checkIn(string $organizationId, string $employeeId, DateTimeImmutable $at, ?int $userId = null): AttendanceRecordModel
    {
        $at = $at->setTimezone(new DateTimeZone('UTC'));

        try {
            return DB::transaction(function () use ($organizationId, $employeeId, $at, $userId): AttendanceRecordModel {
                $this->lockEmployee($organizationId, $employeeId);
                $open = $this->findOpen($organizationId, $employeeId);
                // La règle métier refuse la double arrivée.
                AttendanceRecord::checkIn($employeeId, $at, $open === null ? null : $this->toDomain($open));

                $this->rejectOverlap($organizationId, $employeeId, $at, null);

                return AttendanceRecordModel::create([
                    'organization_id' => $organizationId,
                    'employee_id' => $employeeId,
                    // Le jour de travail est le jour local, pas le jour UTC.
                    'work_on' => $at->setTimezone($this->timezone())->format('Y-m-d'),
                    'check_in_at' => $at,
                    'status' => 'open',
                    'created_by' => $userId,
                    'updated_by' => $userId,
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            // Deux requêtes simultanées : l'index unique de la base a refusé la seconde.
            throw AttendanceException::alreadyCheckedIn();
        }
    }

    public function checkOut(string $organizationId, string $employeeId, DateTimeImmutable $at, ?int $userId = null): AttendanceRecordModel
    {
        $at = $at->setTimezone(new DateTimeZone('UTC'));

        return DB::transaction(function () use ($organizationId, $employeeId, $at, $userId): AttendanceRecordModel {
            $this->lockEmployee($organizationId, $employeeId);
            $row = $this->findOpen($organizationId, $employeeId);
            if ($row === null) {
                throw AttendanceException::notCheckedIn();
            }
            // La règle métier refuse un départ avant l'arrivée.
            $this->toDomain($row)->checkOut($at);
            $this->rejectOverlap($organizationId, $employeeId, DateTimeImmutable::createFromInterface($row->check_in_at), $at, $row->id);
            $row->update(['check_out_at' => $at, 'status' => 'closed', 'updated_by' => $userId]);

            return $row;
        });
    }

    /**
     * Corrige un pointage et enregistre la trace (qui, quand, motif, anciennes et nouvelles valeurs)
     * dans la même transaction : pas de correction sans trace.
     */
    public function correct(
        string $organizationId,
        string $recordId,
        ?DateTimeImmutable $newCheckIn,
        ?DateTimeImmutable $newCheckOut,
        string $reason,
        DateTimeImmutable $now,
        int $userId,
    ): AttendanceRecordModel {
        $utc = new DateTimeZone('UTC');
        $newCheckIn = $newCheckIn?->setTimezone($utc);
        $newCheckOut = $newCheckOut?->setTimezone($utc);

        return DB::transaction(function () use ($organizationId, $recordId, $newCheckIn, $newCheckOut, $reason, $now, $userId): AttendanceRecordModel {
            $employeeId = AttendanceRecordModel::query()
                ->where('organization_id', $organizationId)
                ->whereKey($recordId)
                ->value('employee_id');
            if ($employeeId === null) {
                throw AttendanceException::notFound();
            }
            $this->lockEmployee($organizationId, $employeeId);
            $row = AttendanceRecordModel::query()
                ->where('organization_id', $organizationId)
                ->where('employee_id', $employeeId)
                ->whereKey($recordId)
                ->lockForUpdate()
                ->first();
            if ($row === null) {
                throw AttendanceException::notFound();
            }

            // La règle métier valide la correction (motif, futur, ordre, changement réel).
            $corrected = $this->toDomain($row)->corrected($newCheckIn, $newCheckOut, $reason, $now);
            $newOut = $corrected->checkOutAt();
            $newStatus = $newOut === null ? 'open' : 'corrected';
            $this->rejectOverlap($organizationId, $employeeId, $corrected->checkInAt, $newOut, $row->id);

            AttendanceCorrectionModel::create([
                'organization_id' => $organizationId,
                'attendance_record_id' => $row->id,
                'employee_id' => $row->employee_id,
                'old_check_in_at' => $row->check_in_at,
                'old_check_out_at' => $row->check_out_at,
                'old_status' => $row->status,
                'new_check_in_at' => $corrected->checkInAt,
                'new_check_out_at' => $newOut,
                'new_status' => $newStatus,
                'reason' => trim($reason),
                'corrected_by' => $userId,
            ]);

            $row->update([
                'check_in_at' => $corrected->checkInAt,
                'check_out_at' => $newOut,
                'work_on' => $corrected->checkInAt->setTimezone($this->timezone())->format('Y-m-d'),
                'status' => $newStatus,
                'updated_by' => $userId,
            ]);

            return $row;
        });
    }

    /**
     * Pointages du jour local de $now, plus un éventuel pointage resté ouvert depuis la veille.
     *
     * @return Collection<int, AttendanceRecordModel>
     */
    public function day(string $organizationId, string $employeeId, DateTimeImmutable $now): Collection
    {
        $date = $now->setTimezone($this->timezone())->format('Y-m-d');

        return AttendanceRecordModel::query()
            ->where('organization_id', $organizationId)
            ->where('employee_id', $employeeId)
            ->where(function ($query) use ($date): void {
                $query->whereDate('work_on', $date)->orWhereNull('check_out_at');
            })
            ->orderBy('check_in_at')
            ->get();
    }

    /**
     * Historique des corrections d'un pointage, de la plus ancienne à la plus récente.
     *
     * @return Collection<int, AttendanceCorrectionModel>
     */
    public function corrections(string $organizationId, string $recordId): Collection
    {
        $exists = AttendanceRecordModel::query()
            ->where('organization_id', $organizationId)
            ->where('id', $recordId)
            ->exists();
        if (! $exists) {
            throw AttendanceException::notFound();
        }

        return AttendanceCorrectionModel::query()
            ->where('organization_id', $organizationId)
            ->where('attendance_record_id', $recordId)
            ->orderBy('created_at')
            ->get();
    }

    private function lockEmployee(string $organizationId, string $employeeId): void
    {
        // A single transaction-scoped lock serializes reads and writes for this employee.
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::select('select pg_advisory_xact_lock(hashtext(?), hashtext(?))', [
                'afree_hr_attendance:'.$organizationId, $employeeId,
            ]);
        }
    }

    private function rejectOverlap(
        string $organizationId,
        string $employeeId,
        DateTimeImmutable $start,
        ?DateTimeImmutable $end,
        ?string $exceptId = null,
    ): void {
        // Half-open intervals: an arrival at the exact previous departure is allowed.
        if ($end !== null && $start == $end) {
            return;
        }
        $timeZone = new DateTimeZone('UTC');
        $query = AttendanceRecordModel::query()
            ->where('organization_id', $organizationId)
            ->where('employee_id', $employeeId)
            ->where(function ($query) use ($start, $timeZone): void {
                $query->whereNull('check_out_at')->orWhere(function ($query) use ($start, $timeZone): void {
                    $query->whereColumn('check_out_at', '>', 'check_in_at')
                        ->where('check_out_at', '>', $start->setTimezone($timeZone));
                });
            });
        if ($exceptId !== null) {
            $query->where('id', '!=', $exceptId);
        }
        if ($end !== null) {
            $query->where('check_in_at', '<', $end->setTimezone($timeZone));
        }
        if ($query->exists()) {
            throw AttendanceException::overlap();
        }
    }

    private function findOpen(string $organizationId, string $employeeId): ?AttendanceRecordModel
    {
        return AttendanceRecordModel::query()
            ->where('organization_id', $organizationId)
            ->where('employee_id', $employeeId)
            ->whereNull('check_out_at')
            ->lockForUpdate()
            ->first();
    }

    private function toDomain(AttendanceRecordModel $row): AttendanceRecord
    {
        return AttendanceRecord::restore(
            $row->employee_id,
            DateTimeImmutable::createFromInterface($row->check_in_at),
            $row->check_out_at === null ? null : DateTimeImmutable::createFromInterface($row->check_out_at),
        );
    }
}
