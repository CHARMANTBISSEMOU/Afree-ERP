<?php

declare(strict_types=1);

namespace Afree\Billing\Http\Middleware;

use Afree\Billing\Contracts\Exceptions\BillingException;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/** Normalise les erreurs de l'API Facturation selon RFC 9457 (Problem Details). */
final class BillingApiProblemResponses
{
    public function handle(Request $request, Closure $next): mixed
    {
        $incomingCorrelation = $request->header('X-Correlation-Id');
        $correlationId = is_string($incomingCorrelation) && trim($incomingCorrelation) !== ''
            ? trim($incomingCorrelation)
            : (string) Str::uuid7();
        $request->headers->set('X-Correlation-Id', $correlationId);

        try {
            $response = $next($request);
        } catch (BillingException $exception) {
            return $this->problem(
                $exception->httpStatus(),
                $correlationId,
                ['payment' => [$exception->getMessage()]],
                $exception->errorCode(),
                $exception->getMessage(),
            );
        } catch (Throwable $exception) {
            $status = match (true) {
                $exception instanceof ValidationException => 422,
                $exception instanceof AuthenticationException => 401,
                $exception instanceof HttpExceptionInterface => $exception->getStatusCode(),
                default => 500,
            };
            $errors = $exception instanceof ValidationException ? $exception->errors() : [];

            return $this->problem($status, $correlationId, $errors);
        }

        $responseException = property_exists($response, 'exception') ? $response->exception : null;
        if ($responseException instanceof BillingException) {
            return $this->problem(
                $responseException->httpStatus(),
                $correlationId,
                ['payment' => [$responseException->getMessage()]],
                $responseException->errorCode(),
                $responseException->getMessage(),
            );
        }

        $status = $response->getStatusCode();
        if ($response->isRedirection()
            && str_starts_with($request->path(), 'api/v1/billing/')
            && $request->user() === null) {
            return $this->problem(401, $correlationId);
        }

        if ($status < 400 || $response->headers->get('Content-Type') === 'application/problem+json') {
            $response->headers->set('X-Correlation-Id', $correlationId);

            return $response;
        }

        $errors = [];
        $payload = json_decode((string) $response->getContent(), true);
        if (is_array($payload) && is_array($payload['errors'] ?? null)) {
            $errors = $payload['errors'];
        }

        return $this->problem($status, $correlationId, $errors);
    }

    /** @param array<string, mixed> $errors */
    private function problem(
        int $status,
        string $correlationId,
        array $errors = [],
        ?string $code = null,
        ?string $detail = null,
    ): mixed {
        $title = match ($status) {
            401 => 'Authentification requise',
            403 => 'Accès refusé',
            404 => 'Ressource introuvable',
            405 => 'Méthode non autorisée',
            409 => 'Conflit métier',
            422 => 'Paramètres invalides',
            429 => 'Trop de requêtes',
            default => $status >= 500 ? 'Erreur du serveur' : 'Requête incorrecte',
        };

        $problem = [
            'type' => 'about:blank',
            'title' => $title,
            'status' => $status,
            'correlation_id' => $correlationId,
        ];

        if ($code !== null) {
            $problem['code'] = $code;
        }
        if ($detail !== null) {
            $problem['detail'] = $detail;
        }
        if ($errors !== []) {
            $problem['errors'] = $errors;
        }

        return response()->json($problem, $status)
            ->header('Content-Type', 'application/problem+json')
            ->header('X-Correlation-Id', $correlationId);
    }
}
