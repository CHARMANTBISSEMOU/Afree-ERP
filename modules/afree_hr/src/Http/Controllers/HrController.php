<?php

declare(strict_types=1);

namespace Afree\Hr\Http\Controllers;

use Afree\Hr\Http\Api\DomainErrorMapper;
use Afree\Hr\Http\Api\HrProblem;
use Afree\Hr\Security\HrGate;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Concepts POO / PHP utilisés :
 * - Classe abstraite : la base commune des contrôleurs du module, que l'on ne crée jamais directement.
 * - Fonction anonyme (callable) : respond() exécute l'action qu'on lui passe et attrape ses erreurs.
 * - abort_unless : interrompt la requête avec un code HTTP si la condition est fausse.
 *
 * Base des contrôleurs de l'API des ressources humaines. Les contrôleurs ne contiennent aucune règle métier :
 * ils vérifient le droit, appellent un service et renvoient la réponse.
 */
abstract class HrController
{
    public function __construct(protected readonly HrGate $gate) {}

    /** Organisation active de la requête, fournie par le garde du socle. */
    protected function organizationId(Request $request): string
    {
        $organizationId = $request->attributes->get('organization_id');

        abort_unless(is_string($organizationId) && $organizationId !== '', 403);

        return $organizationId;
    }

    /** Vérifie le droit précis de l'opération (403 sinon) et renvoie l'organisation active. */
    protected function authorizeAction(Request $request, string $code): string
    {
        $organizationId = $this->organizationId($request);
        $user = $request->user();

        abort_unless(
            $user !== null && $this->gate->allows((int) $user->getAuthIdentifier(), $organizationId, $code),
            403,
        );

        return $organizationId;
    }

    protected function correlationId(Request $request): string
    {
        return (string) ($request->header('X-Request-Id') ?: Str::uuid7());
    }

    /**
     * Exécute l'action. Une erreur métier du module devient une réponse Problem Details
     * avec son code HTTP et son code hr.motif ; toute autre erreur continue son chemin.
     *
     * @param  callable(): Response  $action
     */
    protected function respond(callable $action): Response
    {
        try {
            return $action();
        } catch (Throwable $error) {
            $mapped = DomainErrorMapper::map($error);

            if ($mapped === null) {
                throw $error;
            }

            return HrProblem::response($mapped[0], [], $mapped[1]);
        }
    }
}