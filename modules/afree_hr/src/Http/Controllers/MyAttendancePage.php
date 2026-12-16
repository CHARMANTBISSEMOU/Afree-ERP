<?php

declare(strict_types=1);

namespace Afree\Hr\Http\Controllers;

use Afree\Hr\Http\Requests\AttendanceRequest;
use Afree\Hr\Security\AttendanceGate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** HTML adapter for the existing personal attendance operations. */
final class MyAttendancePage
{
    public function show(Request $request, AttendanceController $attendance, AttendanceGate $gate): View
    {
        $result = $attendance->today($request);
        $payload = $result->getData(true);

        return view('hr::attendance.mine', [
            'day' => $payload['data'] ?? null,
            'problem' => $payload['title'] ?? null,
            'canWrite' => $gate->allows((int) $request->user()->id, (string) $request->attributes->get('organization_id'), AttendanceGate::WRITE),
        ]);
    }

    public function arrive(AttendanceRequest $request, AttendanceController $attendance, AttendanceGate $gate): RedirectResponse
    {
        $this->guardPersonal($request, $gate);
        $result = $attendance->checkIn($request);

        return $this->back($result->isSuccessful(), $result->getData(true)['title'] ?? null);
    }

    public function depart(AttendanceRequest $request, AttendanceController $attendance, AttendanceGate $gate): RedirectResponse
    {
        $this->guardPersonal($request, $gate);
        $result = $attendance->checkOut($request);

        return $this->back($result->isSuccessful(), $result->getData(true)['title'] ?? null);
    }

    private function guardPersonal(AttendanceRequest $request, AttendanceGate $gate): void
    {
        abort_if($request->validated('employee_id') !== null, 403);
        abort_unless($gate->allows((int) $request->user()->id, (string) $request->attributes->get('organization_id'), AttendanceGate::READ), 403);
    }

    private function back(bool $ok, ?string $problem): RedirectResponse
    {
        $response = redirect()->route('hr.attendance.mine');

        return $ok ? $response->with('module_status', 'Votre pointage a été enregistré.')
            : $response->withErrors(['attendance' => $problem ?? 'Le pointage n’a pas pu être enregistré.']);
    }
}
