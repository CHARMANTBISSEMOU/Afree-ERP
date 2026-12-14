<?php

declare(strict_types=1);

namespace Afree\Hr\Http\Api;

use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Concepts POO / PHP utilisés :
 * - Middleware : une classe qui entoure une requête, avant et après le contrôleur.
 * - try / catch : on attrape les erreurs qui arrivent jusqu'ici et on les transforme en réponse propre.
 * - Normalisation : Laravel peut transformer lui-même une erreur en réponse avant qu'on la voie ;
 *   on remet donc aussi la réponse finale au format Problem Details.
 *
 * Normalise les erreurs HTTP de l'API des ressources humaines selon le format Problem Details.
 */
final class ApiProblemResponses
{
    public function handle(Request $request, Closure $next): mixed
    {
        try {
            $response = $next($request);
        } catch (Throwable $exception) {
            return $this->fromException($exception);
        }

        return $this->normalize($request, $response);
    }

    private function fromException(Throwable $exception): Response
    {
        $mapped = DomainErrorMapper::map($exception);

        if ($mapped !== null) {
            return HrProblem::response($mapped[0], [], $mapped[1]);
        }

        $status = match (true) {
            $exception instanceof ValidationException => 422,
            $exception instanceof AuthenticationException => 401,
            $exception instanceof HttpExceptionInterface => $exception->getStatusCode(),
            default => 500,
        };

        $errors = $exception instanceof ValidationException ? $exception->errors() : [];

        return HrProblem::response($status, $errors);
    }

    private function normalize(Request $request, Response $response): Response
    {
        // Un visiteur non connecté est renvoyé vers la page de connexion : pour l'API, c'est une erreur 401.
        if (
            $response->isRedirection()
            && str_starts_with($request->path(), 'api/v1/hr')
            && $request->user() === null
        ) {
            return HrProblem::response(401);
        }

        $status = $response->getStatusCode();

        if ($status < 400 || $response->headers->get('Content-Type') === 'application/problem+json') {
            return $response;
        }

        $errors = [];
        $payload = json_decode((string) $response->getContent(), true);

        if (is_array($payload) && is_array($payload['errors'] ?? null)) {
            $errors = $payload['errors'];
        }

        return HrProblem::response($status, $errors);
    }
}