<?php

declare(strict_types=1);

namespace Afree\Hr\Http\Controllers;

use Afree\Hr\Application\DepartmentService;
use Afree\Hr\Contracts\Exceptions\DepartmentNotFound;
use Afree\Hr\Contracts\Services\DepartmentQuery;
use Afree\Hr\Http\Requests\StoreDepartmentRequest;
use Afree\Hr\Http\Requests\UpdateDepartmentRequest;
use Afree\Hr\Http\Resources\DepartmentResource;
use Afree\Hr\Security\HrGate;
use DateTimeImmutable;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Concepts POO / PHP utilisés :
 * - Injection de dépendances : le constructeur reçoit le service (écriture) et le contrat DepartmentQuery (lecture).
 * - Contrôleur mince : aucune règle métier ici. Les règles sont dans le domaine et le service.
 * - Opérateur ?? avec throw : si la lecture ne renvoie rien, on lève l'erreur « introuvable ».
 *
 * API des départements : /api/v1/hr/departments.
 */
final class DepartmentController extends HrController
{
    public function __construct(
        HrGate $gate,
        private readonly DepartmentService $departments,
        private readonly DepartmentQuery $query,
    ) {
        parent::__construct($gate);
    }

    /** Départements proposés dans les listes de choix : les départements supprimés n'y figurent pas. */
    public function index(Request $request): Response
    {
        $organizationId = $this->authorizeAction($request, 'hr.department.read');

        return DepartmentResource::collection($this->query->listActive($organizationId))->response($request);
    }

    /** Lecture d'un département, même supprimé (il reste lisible, avec deleted = true). */
    public function show(Request $request, string $department): Response
    {
        return $this->respond(function () use ($request, $department): Response {
            $organizationId = $this->authorizeAction($request, 'hr.department.read');
            $summary = $this->query->findById($organizationId, $department)
                ?? throw new DepartmentNotFound($department);

            return (new DepartmentResource($summary))->response($request);
        });
    }

    public function store(StoreDepartmentRequest $request): Response
    {
        $organizationId = $this->organizationId($request);
        $data = $request->validated();

        return $this->respond(function () use ($request, $organizationId, $data): Response {
            $created = $this->departments->create(
                $organizationId,
                $this->correlationId($request),
                $data['name'],
                $data['description'] ?? null,
                isset($data['manager_user_id']) ? (int) $data['manager_user_id'] : null,
            );

            return (new DepartmentResource($created))->response($request)->setStatusCode(201);
        });
    }

    public function update(UpdateDepartmentRequest $request, string $department): Response
    {
        $organizationId = $this->organizationId($request);
        $data = $request->validated();

        return $this->respond(function () use ($request, $organizationId, $department, $data): Response {
            $updated = $this->departments->update(
                $organizationId,
                $department,
                $data['name'],
                $data['description'] ?? null,
                isset($data['manager_user_id']) ? (int) $data['manager_user_id'] : null,
            );

            return (new DepartmentResource($updated))->response($request);
        });
    }

    /** Suppression logique : le département reste lisible, mais n'apparaît plus dans les listes. */
    public function destroy(Request $request, string $department): Response
    {
        return $this->respond(function () use ($request, $department): Response {
            $organizationId = $this->authorizeAction($request, 'hr.department.delete');

            $this->departments->delete($organizationId, $department, new DateTimeImmutable());

            return response()->noContent();
        });
    }
}