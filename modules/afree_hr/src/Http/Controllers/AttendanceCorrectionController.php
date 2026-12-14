<?php

declare(strict_types=1);

namespace Afree\Hr\Http\Controllers;

use Afree\Base\Tenancy\OrganizationContext;
use Afree\Hr\Application\Attendance\AttendanceService;
use Afree\Hr\Domain\Attendance\AttendanceException;
use Afree\Hr\Http\Requests\CorrectAttendanceRequest;
use Afree\Hr\Infrastructure\Models\AttendanceCorrectionModel;
use Afree\Hr\Infrastructure\Models\AttendanceRecordModel;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AttendanceCorrectionController
{
    public function __construct(
        private readonly OrganizationContext $context,
        private readonly AttendanceService $service,
    ) {}

    public function correct(CorrectAttendanceRequest $request, string $record): JsonResponse
    {
        $organizationId = (string) $request->attributes->get('organization_id');
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));

        try {
            $updated = $this->service->correct(
                $organizationId,
                $record,
                $this->utc($request->validated('check_in_at')),
                $this->utc($request->validated('check_out_at')),
                (string) $request->validated('reason'),
                $now,
                (int) $request->user()->id,
            );
        } catch (AttendanceException $e) {
            return $this->problem($e);
        }

        return response()->json(['data' => $this->payload($updated)]);
    }

    public function corrections(Request $request, string $record): JsonResponse
    {
        $organizationId = (string) $request->attributes->get('organization_id');
        abort_unless($this->context->permits((int) $request->user()->id, $organizationId, 'hr.attendance.correct'), 403);

        try {
            $corrections = $this->service->corrections($organizationId, $record);
        } catch (AttendanceException $e) {
            return $this->problem($e);
        }

        return response()->json(['data' => $corrections->map(fn (AttendanceCorrectionModel $c): array => [
            'id' => $c->id,
            'old_check_in_at' => $c->old_check_in_at->toIso8601ZuluString(),
            'old_check_out_at' => $c->old_check_out_at?->toIso8601ZuluString(),
            'old_status' => $c->old_status,
            'new_check_in_at' => $c->new_check_in_at->toIso8601ZuluString(),
            'new_check_out_at' => $c->new_check_out_at?->toIso8601ZuluString(),
            'new_status' => $c->new_status,
            'reason' => $c->reason,
            'corrected_by' => (int) $c->corrected_by,
            'corrected_at' => $c->created_at->toIso8601ZuluString(),
        ])->values()->all()]);
    }

    private function utc(mixed $value): ?DateTimeImmutable
    {
        return $value === null ? null : (new DateTimeImmutable((string) $value))->setTimezone(new DateTimeZone('UTC'));
    }

    private function problem(AttendanceException $e): JsonResponse
    {
        $status = match ($e->errorCode) {
            'hr.attendance.not_found' => 404,
            'hr.attendance.reason_required',
            'hr.attendance.in_future',
            'hr.attendance.invalid_order',
            'hr.attendance.no_change' => 422,
            default => 409,
        };

        return response()->json([
            'type' => 'about:blank',
            'title' => $e->getMessage(),
            'status' => $status,
            'code' => $e->errorCode,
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
