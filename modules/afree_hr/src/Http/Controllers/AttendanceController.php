<?php

declare(strict_types=1);

namespace Afree\Hr\Http\Controllers;

use Afree\Hr\Application\Attendance\AttendanceService;
use Afree\Hr\Application\Attendance\EmployeeLookup;
use Afree\Hr\Domain\Attendance\AttendanceException;
use Afree\Hr\Http\Requests\AttendanceRequest;
use Afree\Hr\Infrastructure\Models\AttendanceRecordModel;
use Afree\Hr\Security\AttendanceGate;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Http\JsonResponse;

final class AttendanceController
{
    public function __construct(
        private readonly AttendanceGate $gate,
        private readonly AttendanceService $service,
        private readonly EmployeeLookup $employees,
    ) {}

    public function checkIn(AttendanceRequest $request): JsonResponse
    {
        return $this->run($request, true);
    }

    public function checkOut(AttendanceRequest $request): JsonResponse
    {
        return $this->run($request, false);
    }

    private function run(AttendanceRequest $request, bool $in): JsonResponse
    {
        $userId = (int) $request->user()->id;
        $organizationId = (string) $request->attributes->get('organization_id');
        abort_unless($this->gate->allows($userId, $organizationId, AttendanceGate::WRITE), 403);

        $requested = $request->validated('employee_id');
        if ($requested !== null) {
            // Pointage pour un tiers : opération administrative, droit réellement attribué exigé.
            abort_unless($this->gate->grants($userId, $organizationId, AttendanceGate::CORRECT), 403);
            $employeeId = (string) $requested;
            if (! $this->employees->existsInOrganization($employeeId, $organizationId)) {
                return $this->problem('Dossier RH introuvable dans cette organisation.', 404, 'hr.attendance.unknown_employee');
            }
        } else {
            $employeeId = $this->employees->employeeIdForUser($userId, $organizationId);
            if ($employeeId === null) {
                return $this->problem('Aucun dossier RH n\'est associé à ce compte.', 403, 'hr.attendance.no_employee');
            }
        }

        // L'heure vient du serveur, jamais du client.
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));

        try {
            $record = $in
                ? $this->service->checkIn($organizationId, $employeeId, $now, $userId)
                : $this->service->checkOut($organizationId, $employeeId, $now, $userId);
        } catch (AttendanceException $e) {
            $status = $e->errorCode === 'hr.attendance.invalid_order' ? 422 : 409;

            return $this->problem($e->getMessage(), $status, $e->errorCode);
        }

        return response()->json(['data' => $this->payload($record)], $in ? 201 : 200);
    }

    private function problem(string $title, int $status, string $code): JsonResponse
    {
        return response()->json([
            'type' => 'about:blank',
            'title' => $title,
            'status' => $status,
            'code' => $code,
        ], $status)->header('Content-Type', 'application/problem+json');
    }

    /** @return array<string, mixed> */
    private function payload(AttendanceRecordModel $record): array
    {
        return [
            'id' => $record->id,
            'employee_id' => $record->employee_id,
            'status' => $record->status,
            'check_in_at' => $record->check_in_at->toIso8601ZuluString(),
            'check_out_at' => $record->check_out_at?->toIso8601ZuluString(),
        ];
    }
}
