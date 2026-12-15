<?php

declare(strict_types=1);

namespace Afree\Hr\Http\Controllers;

use Afree\Hr\Application\TeamMemberService;
use Afree\Hr\Application\TeamService;
use Afree\Hr\Domain\Team;
use Afree\Hr\Domain\TeamRepository;
use Afree\Hr\Infrastructure\Models\TeamRecord;
use Afree\Hr\Security\HrGate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** API de gestion des équipes et de leurs membres. */
final class TeamController extends HrController
{
    public function __construct(
        HrGate $gate,
        private readonly TeamService $teams,
        private readonly TeamMemberService $members,
        private readonly TeamRepository $teamRepository,
    ) {
        parent::__construct($gate);
    }

    public function index(Request $request): JsonResponse
    {
        $organizationId = $this->authorizeAction($request, 'hr.team.read');
        $filters = $request->validate([
            'department_id' => ['sometimes', 'nullable', 'uuid'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $query = TeamRecord::query()->forOrganization($organizationId);
        if (! empty($filters['department_id'])) {
            $query->where('department_id', $filters['department_id']);
        }

        $teams = $query->orderBy('name')
            ->paginate((int) ($filters['per_page'] ?? 20))
            ->withQueryString();

        return response()->json($teams->through(fn (TeamRecord $team): array => $this->recordData($team)));
    }

    public function show(Request $request, string $team): Response
    {
        return $this->respond(function () use ($request, $team): Response {
            $organizationId = $this->authorizeAction($request, 'hr.team.read');
            $record = TeamRecord::query()->forOrganization($organizationId)->findOrFail($team);

            return response()->json(['data' => $this->recordData($record)]);
        });
    }

    public function store(Request $request): Response
    {
        $organizationId = $this->authorizeAction($request, 'hr.team.create');
        $data = $request->validate([
            'department_id' => ['required', 'uuid'],
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:5000'],
            'lead_user_id' => ['nullable', 'integer', 'min:1'],
        ]);

        return $this->respond(function () use ($request, $organizationId, $data): Response {
            $team = $this->teams->create(
                $organizationId,
                $data['department_id'],
                $data['name'],
                $data['description'] ?? null,
                isset($data['lead_user_id']) ? (int) $data['lead_user_id'] : null,
            );

            return response()->json(['data' => $this->teamData($team)], 201);
        });
    }

    public function update(Request $request, string $team): Response
    {
        $organizationId = $this->authorizeAction($request, 'hr.team.update');
        $data = $request->validate([
            'department_id' => ['sometimes', 'required', 'uuid'],
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'lead_user_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ]);

        return $this->respond(function () use ($request, $organizationId, $team, $data): Response {
            $current = $this->teamRepository->find($organizationId, $team);
            abort_if($current === null, 404);

            $updated = $this->teams->update(
                $organizationId,
                $team,
                $data['name'] ?? $current->name(),
                array_key_exists('description', $data) ? $data['description'] : $current->description(),
                array_key_exists('lead_user_id', $data) ? ($data['lead_user_id'] === null ? null : (int) $data['lead_user_id']) : $current->leadUserId(),
                $data['department_id'] ?? null,
            );

            return response()->json(['data' => $this->teamData($updated)]);
        });
    }

    public function destroy(Request $request, string $team): Response
    {
        return $this->respond(function () use ($request, $team): Response {
            $organizationId = $this->authorizeAction($request, 'hr.team.delete');
            $this->teams->delete($organizationId, $team);

            return response()->noContent();
        });
    }

    public function members(Request $request, string $team): Response
    {
        return $this->respond(function () use ($request, $team): Response {
            $organizationId = $this->authorizeAction($request, 'hr.team_member.read');

            return response()->json(['data' => $this->members->list($organizationId, $team)]);
        });
    }

    public function addMember(Request $request, string $team): Response
    {
        $organizationId = $this->authorizeAction($request, 'hr.team_member.add');
        $data = $request->validate(['user_id' => ['required', 'integer', 'min:1']]);

        return $this->respond(function () use ($request, $organizationId, $team, $data): Response {
            $userId = (int) $data['user_id'];
            $this->members->add($organizationId, $team, $userId, (int) $request->user()->id);

            return response()->json(['data' => ['team_id' => $team, 'user_id' => $userId]], 201);
        });
    }

    public function removeMember(Request $request, string $team, int $user): Response
    {
        return $this->respond(function () use ($request, $team, $user): Response {
            $organizationId = $this->authorizeAction($request, 'hr.team_member.remove');
            $this->members->remove($organizationId, $team, $user);

            return response()->noContent();
        });
    }

    /** @return array<string, mixed> */
    private function recordData(TeamRecord $team): array
    {
        return [
            'id' => $team->id,
            'department_id' => $team->department_id,
            'name' => $team->name,
            'description' => $team->description,
            'lead_user_id' => $team->lead_user_id,
        ];
    }

    /** @return array<string, mixed> */
    private function teamData(Team $team): array
    {
        return [
            'id' => $team->id(),
            'department_id' => $team->departmentId(),
            'name' => $team->name(),
            'description' => $team->description(),
            'lead_user_id' => $team->leadUserId(),
        ];
    }
}
