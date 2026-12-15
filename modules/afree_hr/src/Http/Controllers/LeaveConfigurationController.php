<?php

declare(strict_types=1);

namespace Afree\Hr\Http\Controllers;

use Afree\Hr\Infrastructure\Models\Employee;
use Afree\Hr\Infrastructure\Models\LeaveBalance;
use Afree\Hr\Infrastructure\Models\LeaveType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/** Configuration des types de congé et des soldes annuels par organisation. */
final class LeaveConfigurationController extends HrController
{
    public function indexTypes(Request $request): JsonResponse
    {
        $organizationId = $this->authorizeAction($request, 'hr.leave_type.read');
        $filters = $request->validate([
            'status' => ['sometimes', 'in:active,archived'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $query = LeaveType::query()->where('organization_id', $organizationId);
        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        return response()->json($query->orderBy('name')->paginate((int) ($filters['per_page'] ?? 30))->withQueryString());
    }

    public function showType(Request $request, string $leaveType): Response
    {
        $organizationId = $this->authorizeAction($request, 'hr.leave_type.read');
        $type = LeaveType::query()->where('organization_id', $organizationId)->findOrFail($leaveType);

        return response()->json(['data' => $type]);
    }

    public function storeType(Request $request): Response
    {
        $organizationId = $this->authorizeAction($request, 'hr.leave_type.create');
        $data = $request->validate([
            'code' => ['required', 'string', 'max:30', 'alpha_dash:ascii', Rule::unique('hr_leave_types', 'code')->where('organization_id', $organizationId)],
            'name' => ['required', 'string', 'max:120'],
            'is_paid' => ['sometimes', 'boolean'],
            'annual_days' => ['sometimes', 'integer', 'min:0', 'max:65535'],
            'requires_approval' => ['sometimes', 'boolean'],
        ]);

        return $this->respond(function () use ($request, $organizationId, $data): Response {
            $type = LeaveType::query()->create($data + [
                'organization_id' => $organizationId,
                'is_paid' => true,
                'annual_days' => 0,
                'requires_approval' => true,
                'status' => 'active',
                'created_by' => (int) $request->user()->id,
                'updated_by' => (int) $request->user()->id,
            ]);

            return response()->json(['data' => $type], 201);
        });
    }

    public function updateType(Request $request, string $leaveType): Response
    {
        $organizationId = $this->authorizeAction($request, 'hr.leave_type.update');
        $type = LeaveType::query()->where('organization_id', $organizationId)->findOrFail($leaveType);
        $data = $request->validate([
            'code' => ['sometimes', 'required', 'string', 'max:30', 'alpha_dash:ascii', Rule::unique('hr_leave_types', 'code')->where('organization_id', $organizationId)->ignore($type->id)],
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'is_paid' => ['sometimes', 'boolean'],
            'annual_days' => ['sometimes', 'integer', 'min:0', 'max:65535'],
            'requires_approval' => ['sometimes', 'boolean'],
            'status' => ['sometimes', 'required', 'in:active,archived'],
        ]);

        return $this->respond(function () use ($request, $type, $data): Response {
            $type->update($data + ['updated_by' => (int) $request->user()->id]);

            return response()->json(['data' => $type->fresh()]);
        });
    }

    /** DELETE archives the type so request history and foreign keys remain intact. */
    public function destroyType(Request $request, string $leaveType): Response
    {
        $organizationId = $this->authorizeAction($request, 'hr.leave_type.update');
        $type = LeaveType::query()->where('organization_id', $organizationId)->findOrFail($leaveType);
        $type->update(['status' => 'archived', 'updated_by' => (int) $request->user()->id]);

        return response()->noContent();
    }

    public function indexBalances(Request $request): JsonResponse
    {
        $organizationId = $this->authorizeAction($request, 'hr.leave_balance.read');
        $filters = $request->validate([
            'employee_id' => ['sometimes', 'nullable', 'uuid'],
            'year' => ['sometimes', 'integer', 'min:2000', 'max:9999'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $query = LeaveBalance::query()->where('organization_id', $organizationId);
        if (! empty($filters['employee_id'])) {
            $query->where('employee_id', $filters['employee_id']);
        }
        if (isset($filters['year'])) {
            $query->where('year', $filters['year']);
        }

        return response()->json($query->orderByDesc('year')->orderBy('employee_id')->paginate((int) ($filters['per_page'] ?? 30))->withQueryString());
    }

    public function showBalance(Request $request, string $balance): Response
    {
        $organizationId = $this->authorizeAction($request, 'hr.leave_balance.read');
        $record = LeaveBalance::query()->where('organization_id', $organizationId)->findOrFail($balance);

        return response()->json(['data' => $record]);
    }

    /** Crée un solde annuel ou remplace son plafond sans perdre les jours déjà en attente. */
    public function saveBalance(Request $request): Response
    {
        $organizationId = $this->authorizeAction($request, 'hr.leave_balance.manage');
        $data = $request->validate([
            'employee_id' => ['required', 'uuid'],
            'leave_type_id' => ['required', 'uuid'],
            'year' => ['required', 'integer', 'min:2000', 'max:9999'],
            'available_days' => ['required', 'integer', 'min:0', 'max:2147483647'],
        ]);

        return $this->respond(function () use ($request, $organizationId, $data): Response {
            abort_unless(Employee::query()->where('organization_id', $organizationId)->whereKey($data['employee_id'])->exists(), 404);
            abort_unless(LeaveType::query()->where('organization_id', $organizationId)->whereKey($data['leave_type_id'])->where('status', 'active')->exists(), 404);

            $balance = DB::transaction(function () use ($request, $organizationId, $data): LeaveBalance {
                $balance = LeaveBalance::query()
                    ->where('organization_id', $organizationId)
                    ->where('employee_id', $data['employee_id'])
                    ->where('leave_type_id', $data['leave_type_id'])
                    ->where('year', $data['year'])
                    ->lockForUpdate()
                    ->first();

                if ($balance !== null && (int) $data['available_days'] < $balance->pending_days) {
                    throw ValidationException::withMessages([
                        'available_days' => 'Le plafond ne peut pas être inférieur aux jours déjà en attente.',
                    ]);
                }

                $created = $balance === null;
                $balance ??= new LeaveBalance();
                $balance->fill([
                    'organization_id' => $organizationId,
                    'employee_id' => $data['employee_id'],
                    'leave_type_id' => $data['leave_type_id'],
                    'year' => (int) $data['year'],
                    'available_days' => (int) $data['available_days'],
                    'created_by' => $created ? (int) $request->user()->id : $balance->created_by,
                    'updated_by' => (int) $request->user()->id,
                ]);
                $balance->save();

                return $balance;
            });

            return response()->json(['data' => $balance->fresh()], $balance->wasRecentlyCreated ? 201 : 200);
        });
    }

    /** Remove a balance only after every pending request using it has been resolved. */
    public function destroyBalance(Request $request, string $balance): Response
    {
        $organizationId = $this->authorizeAction($request, 'hr.leave_balance.manage');
        return $this->respond(function () use ($organizationId, $balance): Response {
            return DB::transaction(function () use ($organizationId, $balance): Response {
                $record = LeaveBalance::query()->where('organization_id', $organizationId)->lockForUpdate()->findOrFail($balance);
                abort_if((int) $record->pending_days > 0, 409, 'Ce solde est utilisé par des demandes en attente.');

                $hasActiveRequests = DB::table('hr_leave_requests')->where('organization_id', $organizationId)
                    ->where('employee_id', $record->employee_id)->where('leave_type_id', $record->leave_type_id)
                    ->whereYear('starts_on', $record->year)
                    ->where(function ($query): void {
                        $query->where('status', 'pending')
                            ->orWhere(fn ($query) => $query->where('status', 'approved')->whereDate('starts_on', '>', now()->toDateString()));
                    })->exists();
                abort_if($hasActiveRequests, 409, 'Ce solde est encore utilisé par des demandes actives.');
                $record->delete();

                return response()->noContent();
            });
        });
    }
}
