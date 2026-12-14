<?php

declare(strict_types=1);

namespace Afree\Crm\Http\Controllers;

use Afree\Crm\Application\Followups\CancelScheduledFollowup;
use Afree\Crm\Application\Followups\ScheduleEmailFollowup;
use Afree\Crm\Http\Requests\ScheduleFollowupRequest;
use Afree\Crm\Security\CrmGate;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

final class FollowupController
{
    public const STATUSES = [
        'scheduled' => 'Programmée',
        'processing' => 'En cours',
        'sent' => 'Envoyée',
        'cancelled' => 'Annulée',
        'failed' => 'En échec',
    ];

    public function index(Request $request, CrmGate $gate): View
    {
        $organizationId = $this->authorizeFor($request, $gate, 'crm.followup.read');
        $status = $request->query('etat');

        $query = DB::table('crm_scheduled_followups')
            ->join('crm_leads', function ($join): void {
                $join->on('crm_leads.id', '=', 'crm_scheduled_followups.lead_id')
                    ->on('crm_leads.organization_id', '=', 'crm_scheduled_followups.organization_id');
            })
            ->where('crm_scheduled_followups.organization_id', $organizationId)
            ->orderByDesc('crm_scheduled_followups.scheduled_at')
            ->select('crm_scheduled_followups.*', 'crm_leads.name as lead_name');

        if (is_string($status) && array_key_exists($status, self::STATUSES)) {
            $query->where('crm_scheduled_followups.status', $status);
        }

        return view('crm::followups.index', [
            'followups' => $query->paginate(20)->withQueryString(),
            'statuses' => self::STATUSES,
            'currentStatus' => is_string($status) ? $status : '',
            'canCancel' => $gate->allows((int) $request->user()->id, $organizationId, 'crm.followup.cancel'),
        ]);
    }

    public function create(Request $request, CrmGate $gate, string $lead): View
    {
        $organizationId = $this->authorizeFor($request, $gate, 'crm.followup.schedule');
        $row = DB::table('crm_leads')
            ->where('organization_id', $organizationId)
            ->where('id', $lead)
            ->first(['id', 'name', 'email', 'status']);

        abort_if($row === null, 404);

        return view('crm::followups.create', [
            'lead' => $row,
            'defaultScheduledAt' => Carbon::now()->addHour()->format('Y-m-d\TH:i'),
        ]);
    }

    public function store(ScheduleFollowupRequest $request, ScheduleEmailFollowup $scheduler, string $lead): RedirectResponse
    {
        $organizationId = $this->organizationId($request);
        $data = $request->validated();
        $tz = is_string($data['timezone'] ?? null) ? $data['timezone'] : config('app.timezone', 'UTC');
        $scheduledAtUtc = Carbon::parse((string) $data['scheduled_at'], $tz)->setTimezone('UTC');

        try {
            $scheduler->handle(
                organizationId: $organizationId,
                leadId: $lead,
                actorUserId: (int) $request->user()->id,
                subject: (string) $data['subject'],
                body: (string) $data['body'],
                scheduledAtUtc: $scheduledAtUtc,
                sendKey: is_string($data['send_key'] ?? null) ? $data['send_key'] : null,
            );
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['scheduled_at' => $e->getMessage()]);
        }

        return redirect()->route('crm.followups.index')->with('module_status', 'Relance e-mail programmée.');
    }

    public function cancel(Request $request, CrmGate $gate, CancelScheduledFollowup $canceller, string $followup): RedirectResponse
    {
        $organizationId = $this->authorizeFor($request, $gate, 'crm.followup.cancel');

        $exists = DB::table('crm_scheduled_followups')
            ->where('organization_id', $organizationId)
            ->where('id', $followup)
            ->exists();
        abort_unless($exists, 404);

        $cancelled = $canceller->handle($organizationId, $followup, (int) $request->user()->id);

        return redirect()->route('crm.followups.index')->with(
            'module_status',
            $cancelled ? 'Relance e-mail annulée.' : 'Cette relance ne peut plus être annulée.'
        );
    }

    public function apiIndex(Request $request, CrmGate $gate): JsonResponse
    {
        $organizationId = $this->authorizeFor($request, $gate, 'crm.followup.read');
        $rows = DB::table('crm_scheduled_followups')
            ->where('organization_id', $organizationId)
            ->orderByDesc('scheduled_at')
            ->limit(50)
            ->get([
                'id', 'lead_id', 'subject', 'scheduled_at', 'status',
                'attempts', 'sent_at', 'cancelled_at', 'transport_reference', 'last_error',
            ]);

        return response()->json(['data' => $rows]);
    }

    public function apiStore(ScheduleFollowupRequest $request, ScheduleEmailFollowup $scheduler, string $id): JsonResponse
    {
        $organizationId = $this->organizationId($request);
        $leadExists = DB::table('crm_leads')
            ->where('organization_id', $organizationId)
            ->where('id', $id)
            ->exists();
        abort_unless($leadExists, 404);

        $data = $request->validated();
        $tz = is_string($data['timezone'] ?? null) ? $data['timezone'] : 'UTC';
        $scheduledAtUtc = Carbon::parse((string) $data['scheduled_at'], $tz)->setTimezone('UTC');

        try {
            $followupId = $scheduler->handle(
                organizationId: $organizationId,
                leadId: $id,
                actorUserId: (int) $request->user()->id,
                subject: (string) $data['subject'],
                body: (string) $data['body'],
                scheduledAtUtc: $scheduledAtUtc,
                sendKey: is_string($data['send_key'] ?? null) ? $data['send_key'] : null,
            );
        } catch (DomainException $e) {
            return response()->json(['code' => 'crm.followup.invalid', 'message' => $e->getMessage()], 422);
        }

        $row = DB::table('crm_scheduled_followups')->where('id', $followupId)->first([
            'id', 'lead_id', 'subject', 'scheduled_at', 'status', 'send_key',
        ]);

        return response()->json(['data' => $row], 201);
    }

    public function apiCancel(Request $request, CrmGate $gate, CancelScheduledFollowup $canceller, string $id): JsonResponse
    {
        $organizationId = $this->authorizeFor($request, $gate, 'crm.followup.cancel');

        $exists = DB::table('crm_scheduled_followups')
            ->where('organization_id', $organizationId)
            ->where('id', $id)
            ->exists();
        abort_unless($exists, 404);

        $cancelled = $canceller->handle($organizationId, $id, (int) $request->user()->id);
        if (! $cancelled) {
            return response()->json(['code' => 'crm.followup.not_cancellable', 'message' => 'Cette relance ne peut plus être annulée.'], 409);
        }

        return response()->json(['data' => ['id' => $id, 'status' => 'cancelled']]);
    }

    private function authorizeFor(Request $request, CrmGate $gate, string $permission): string
    {
        $organizationId = $this->organizationId($request);
        abort_unless($gate->allows((int) $request->user()->id, $organizationId, $permission), 403);

        return $organizationId;
    }

    private function organizationId(Request $request): string
    {
        $organizationId = $request->attributes->get('organization_id');
        abort_unless(is_string($organizationId), 403);

        return $organizationId;
    }
}
