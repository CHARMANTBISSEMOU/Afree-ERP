<?php

declare(strict_types=1);

namespace Afree\Hr\Application\Attendance;

use Afree\Hr\Domain\Attendance\AttendanceException;
use Afree\Hr\Domain\Attendance\AttendanceRecord;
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
