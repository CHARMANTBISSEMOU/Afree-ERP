<?php

declare(strict_types=1);

namespace Afree\Hr\Http\Api;

use Illuminate\Http\JsonResponse;

/**
 * Concepts POO / PHP utilisés :
 * - Méthode statique : aucune dépendance ni état à conserver, on l'appelle directement (HrProblem::response()).
 * - match : choisit le titre selon le code HTTP, sans cascade de if.
 *
 * Réponse d'erreur de l'API au format Problem Details (type application/problem+json).
 * Le champ code est le code d'erreur du module, de la forme hr.motif.
 */
final class HrProblem
{
    /** @param array<string, mixed> $errors */
    public static function response(int $status, array $errors = [], ?string $code = null): JsonResponse
    {
        $title = match ($status) {
            401 => 'Authentification requise',
            403 => 'Accès refusé',
            404 => 'Ressource introuvable',
            405 => 'Méthode non autorisée',
            409 => 'Conflit',
            422 => 'Paramètres invalides',
            429 => 'Trop de requêtes',
            default => $status >= 500 ? 'Erreur du serveur' : 'Requête incorrecte',
        };

        $problem = ['type' => 'about:blank', 'title' => $title, 'status' => $status];

        if ($code !== null) {
            $problem['code'] = $code;
        }

        if ($errors !== []) {
            $problem['errors'] = $errors;
        }

        return response()->json($problem, $status)->header('Content-Type', 'application/problem+json');
    }
}