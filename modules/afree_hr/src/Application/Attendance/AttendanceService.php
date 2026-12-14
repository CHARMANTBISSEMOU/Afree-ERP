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
        try {
            return DB::transaction(function () use ($organizationId, $employeeId, $at, $userId): AttendanceRecordModel {
                $open = $this->findOpen($organizationId, $employeeId);
                // La règle métier refuse la double arrivée.
                AttendanceRecord::checkIn($employeeId, $at, $open === null ? null : $this->toDomain($open));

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
        return DB::transaction(function () use ($organizationId, $employeeId, $at, $userId): AttendanceRecordModel {
            $row = $this->findOpen($organizationId, $employeeId);
            if ($row === null) {
                throw AttendanceException::notCheckedIn();
            }
            // La règle métier refuse un départ avant l'arrivée.
            $this->toDomain($row)->checkOut($at);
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
        return DB::transaction(function () use ($organizationId, $recordId, $newCheckIn, $newCheckOut, $reason, $now, $userId): AttendanceRecordModel {
            $row = AttendanceRecordModel::query()
                ->where('organization_id', $organizationId)
                ->where('id', $recordId)
                ->lockForUpdate()
                ->first();
            if ($row === null) {
                throw AttendanceException::notFound();
            }

            // La règle métier valide la correction (motif, futur, ordre, changement réel).
            $corrected = $this->toDomain($row)->corrected($newCheckIn, $newCheckOut, $reason, $now);
            $newOut = $corrected->checkOutAt();
            $newStatus = $newOut === null ? 'open' : 'corrected';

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
