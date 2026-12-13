<?php

declare(strict_types=1);

namespace Afree\Hr\Http\Controllers;

use Afree\Hr\Application\Attendance\AttendanceService;
use Afree\Hr\Domain\Attendance\AttendanceException;
use Afree\Hr\Http\Requests\AttendanceRequest;
use Afree\Hr\Infrastructure\Models\AttendanceRecordModel;
use Afree\Hr\Security\AttendanceGate;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Http\JsonResponse;

final class AttendanceController
{
    public function __construct(private readonly AttendanceGate $gate, private readonly AttendanceService $service) {}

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

        // L'heure vient du serveur, jamais du client.
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $employeeId = (string) $request->validated('employee_id');

        try {
            $record = $in
                ? $this->service->checkIn($organizationId, $employeeId, $now, $userId)
                : $this->service->checkOut($organizationId, $employeeId, $now, $userId);
        } catch (AttendanceException $e) {
            $status = $e->errorCode === 'hr.attendance.invalid_order' ? 422 : 409;

            return response()->json([
                'type' => 'about:blank',
                'title' => $e->getMessage(),
                'status' => $status,
                'code' => $e->errorCode,
            ], $status)->header('Content-Type', 'application/problem+json');
        }

        return response()->json(['data' => $this->payload($record)], $in ? 201 : 200);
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
