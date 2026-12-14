<?php

declare(strict_types=1);

namespace Afree\Hr\Http\Controllers;

use Afree\Hr\Application\Exceptions\TeamNotFound;
use Afree\Hr\Application\TeamMemberService;
use Afree\Hr\Application\TeamService;
use Afree\Hr\Contracts\Services\TeamQuery;
use Afree\Hr\Http\Requests\AddTeamMemberRequest;
use Afree\Hr\Http\Requests\StoreTeamRequest;
use Afree\Hr\Http\Requests\UpdateTeamRequest;
use Afree\Hr\Http\Resources\TeamResource;
use Afree\Hr\Security\HrGate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Concepts POO / PHP utilisés :
 * - Injection de dépendances : le constructeur reçoit les deux services (écriture) et le contrat
 *   TeamQuery (lecture).
 * - Contrôleur mince : aucune règle métier ici. Les règles sont dans le domaine et les services.
 * - Opérateur ?? avec throw : si la lecture ne renvoie rien, on lève l'erreur « introuvable ».
 *
 * API des équipes et de leurs membres : /api/v1/hr/teams.
 */
final class TeamController extends HrController
{
    public function __construct(
        HrGate $gate,
        private readonly TeamService $teams,
        private readonly TeamMemberService $members,
        private readonly TeamQuery $query,
    ) {
        parent::__construct($gate);
    }

    /** Liste des équipes, limitée à un département avec ?department_id=. */
    public function index(Request $request): Response
    {
        $organizationId = $this->authorizeAction($request, 'hr.team.read');
        $departmentId = $request->query('department_id');

        return TeamResource::collection(
            $this->query->list($organizationId, is_string($departmentId) && $departmentId !== '' ? $departmentId : null),
        )->response($request);
    }

    public function show(Request $request, string $team): Response
    {
        return $this->respond(function () use ($request, $team): Response {
            $organizationId = $this->authorizeAction($request, 'hr.team.read');
            $summary = $this->query->findById($organizationId, $team) ?? throw new TeamNotFound($team);

            return (new TeamResource($summary))->response($request);
        });
    }

    public function store(StoreTeamRequest $request): Response
    {
        $organizationId = $this->organizationId($request);
        $data = $request->validated();

        return $this->respond(function () use ($request, $organizationId, $data): Response {
            $created = $this->teams->create(
                $organizationId,
                $data['department_id'],
                $data['name'],
                $data['description'] ?? null,
                isset($data['lead_user_id']) ? (int) $data['lead_user_id'] : null,
            );

            return (new TeamResource($created))->response($request)->setStatusCode(201);
        });
    }

    public function update(UpdateTeamRequest $request, string $team): Response
    {
        $organizationId = $this->organizationId($request);
        $data = $request->validated();

        return $this->respond(function () use ($request, $organizationId, $team, $data): Response {
            $updated = $this->teams->update(
                $organizationId,
                $team,
                $data['name'],
                $data['description'] ?? null,
                isset($data['lead_user_id']) ? (int) $data['lead_user_id'] : null,
                $data['department_id'],
            );

            return (new TeamResource($updated))->response($request);
        });
    }

    /** Suppression définitive : l'équipe n'est plus lisible ensuite. */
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
            $userIds = $this->members->list($organizationId, $team);

            return new JsonResponse([
                'data' => array_map(static fn (int $userId): array => ['user_id' => $userId], $userIds),
            ]);
        });
    }

    public function addMember(AddTeamMemberRequest $request, string $team): Response
    {
        $organizationId = $this->organizationId($request);
        $userId = (int) $request->validated()['user_id'];
        $actorId = (int) $request->user()->getAuthIdentifier();

        return $this->respond(function () use ($organizationId, $team, $userId, $actorId): Response {
            $this->members->add($organizationId, $team, $userId, $actorId);

            return new JsonResponse(['data' => ['team_id' => $team, 'user_id' => $userId]], 201);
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
}