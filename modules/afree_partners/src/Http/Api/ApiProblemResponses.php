<?php

declare(strict_types=1);

namespace Afree\Partners\Http\Api;

use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Normalise les erreurs HTTP de l'API selon le format Problem Details.
 *
 * Concepts POO / PHP utilisés :
 * - Middleware : enveloppe la suite de la chaîne HTTP (`$next`) avant de rendre la réponse.
 * - Composition : reçoit la requête et la closure suivante au lieu de créer ces objets elle-même.
 * - `Throwable` et `instanceof` permettent de convertir différents types d'erreur en une réponse commune.
 */
final class ApiProblemResponses
{
    public function handle(Request $request, Closure $next): mixed
    {
        try {
            $response = $next($request);
        } catch (Throwable $exception) {
            $status = match (true) {
                $exception instanceof ValidationException => 422,
                $exception instanceof AuthenticationException => 401,
                $exception instanceof HttpExceptionInterface => $exception->getStatusCode(),
                default => 500,
            };
            $errors = [];
            if ($exception instanceof ValidationException) {
                $errors = $exception->errors();
            }

            return $this->problem($status, $errors);
        }

        // Laravel peut transformer l'exception en JsonResponse dans sa propre pipeline,
        // avant que le catch ci-dessus ne la voie. Normaliser aussi la réponse finale.
        $status = $response->getStatusCode();
        if ($response->isRedirection()
            && str_starts_with($request->path(), 'api/v1/partners/')
            && $request->user() === null) {
            return $this->problem(401);
        }
        if ($status < 400 || $response->headers->get('Content-Type') === 'application/problem+json') {
            return $response;
        }

        $errors = [];
        $payload = json_decode((string) $response->getContent(), true);
        if (is_array($payload) && is_array($payload['errors'] ?? null)) {
            $errors = $payload['errors'];
        }

        return $this->problem($status, $errors);
    }

    /** @param array<string, mixed> $errors */
    private function problem(int $status, array $errors = []): mixed
    {
        $title = match ($status) {
            401 => 'Authentification requise',
            403 => 'Accès refusé',
            404 => 'Ressource introuvable',
            405 => 'Méthode non autorisée',
            422 => 'Paramètres invalides',
            429 => 'Trop de requêtes',
            default => $status >= 500 ? 'Erreur du serveur' : 'Requête incorrecte',
        };
        $problem = ['type' => 'about:blank', 'title' => $title, 'status' => $status];
        if ($errors !== []) {
            $problem['errors'] = $errors;
        }

        return response()->json($problem, $status)->header('Content-Type', 'application/problem+json');
    }
}
