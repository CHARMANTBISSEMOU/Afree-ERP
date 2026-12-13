<?php

declare(strict_types=1);

namespace Afree\Partners\Http\Api;

use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/** Normalise les erreurs HTTP de l'API selon le format Problem Details. */
final class ApiProblemResponses
{
    public function handle(Request $request, Closure $next): mixed
    {
        try {
            return $next($request);
        } catch (Throwable $exception) {
            $status = match (true) {
                $exception instanceof ValidationException => 422,
                $exception instanceof AuthenticationException => 401,
                $exception instanceof HttpExceptionInterface => $exception->getStatusCode(),
                default => 500,
            };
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
            if ($exception instanceof ValidationException) {
                $problem['errors'] = $exception->errors();
            }

            return response()->json($problem, $status)->header('Content-Type', 'application/problem+json');
        }
    }
}
