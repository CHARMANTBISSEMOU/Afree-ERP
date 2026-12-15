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
use Illuminate\Http\Request;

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

    /** Liste les pointages de l'organisation pour les personnes disposant du droit de lecture RH. */
    public function index(Request $request): JsonResponse
    {
        $userId = (int) $request->user()->id;
        $organizationId = (string) $request->attributes->get('organization_id');
        abort_unless($this->gate->allows($userId, $organizationId, AttendanceGate::READ), 403);

        $filters = $request->validate([
            'employee_id' => ['sometimes', 'nullable', 'uuid'],
            'from' => ['sometimes', 'nullable', 'date'],
            'to' => array_merge(['sometimes', 'nullable', 'date'], $request->filled('from') ? ['after_or_equal:from'] : []),
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $query = AttendanceRecordModel::query()->where('organization_id', $organizationId);
        if (! empty($filters['employee_id'])) {
            $query->where('employee_id', $filters['employee_id']);
        }
        if (! empty($filters['from'])) {
            $query->whereDate('work_on', '>=', $filters['from']);
        }
        if (! empty($filters['to'])) {
            $query->whereDate('work_on', '<=', $filters['to']);
        }

        $timezone = $this->service->timezone();
        $records = $query->orderByDesc('work_on')
            ->orderByDesc('check_in_at')
            ->paginate((int) ($filters['per_page'] ?? 30))
            ->withQueryString()
            ->through(fn (AttendanceRecordModel $record): array => [
                ...$this->payload($record),
                'work_on' => $record->work_on->format('Y-m-d'),
                'check_in_local' => $record->check_in_at->copy()->setTimezone($timezone)->toIso8601String(),
                'check_out_local' => $record->check_out_at?->copy()->setTimezone($timezone)->toIso8601String(),
            ]);

        return response()->json($records);
    }

    /** État de la journée du compte connecté. */
    public function today(Request $request): JsonResponse
    {
        $userId = (int) $request->user()->id;
        $organizationId = (string) $request->attributes->get('organization_id');
        abort_unless($this->gate->allows($userId, $organizationId, AttendanceGate::READ), 403);

        $employeeId = $this->employees->employeeIdForUser($userId, $organizationId);
        if ($employeeId === null) {
            return $this->problem('Aucun dossier RH n\'est associé à ce compte.', 403, 'hr.attendance.no_employee');
        }

        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $timezone = $this->service->timezone();
        $records = $this->service->day($organizationId, $employeeId, $now);

        $state = 'none';
        if ($records->isNotEmpty()) {
            $state = $records->contains(fn (AttendanceRecordModel $r): bool => $r->check_out_at === null) ? 'open' : 'closed';
        }

        return response()->json(['data' => [
            'date' => $now->setTimezone($timezone)->format('Y-m-d'),
            'timezone' => $timezone->getName(),
            'state' => $state,
            'records' => $records->map(fn (AttendanceRecordModel $r): array => $this->dayPayload($r, $timezone))->values()->all(),
        ]]);
    }

    /** Lecture détaillée d'un pointage de l'organisation active. */
    public function show(Request $request, string $record): JsonResponse
    {
        $userId = (int) $request->user()->id;
        $organizationId = (string) $request->attributes->get('organization_id');
        abort_unless($this->gate->allows($userId, $organizationId, AttendanceGate::READ), 403);
        $attendance = AttendanceRecordModel::query()
            ->where('organization_id', $organizationId)
            ->findOrFail($record);
        $timezone = $this->service->timezone();

        return response()->json(['data' => [
            ...$this->payload($attendance),
            'work_on' => $attendance->work_on->format('Y-m-d'),
            'check_in_local' => $attendance->check_in_at->copy()->setTimezone($timezone)->toIso8601String(),
            'check_out_local' => $attendance->check_out_at?->copy()->setTimezone($timezone)->toIso8601String(),
        ]]);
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

    /** @return array<string, mixed> */
    private function dayPayload(AttendanceRecordModel $record, DateTimeZone $timezone): array
    {
        return [
            'id' => $record->id,
            'status' => $record->status,
            'check_in_at' => $record->check_in_at->toIso8601ZuluString(),
            'check_out_at' => $record->check_out_at?->toIso8601ZuluString(),
            'check_in_local' => $record->check_in_at->copy()->setTimezone($timezone)->toIso8601String(),
            'check_out_local' => $record->check_out_at?->copy()->setTimezone($timezone)->toIso8601String(),
        ];
    }
}
