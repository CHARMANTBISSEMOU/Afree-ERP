<?php

declare(strict_types=1);

namespace Afree\Hr\Http\Api;

use Afree\Hr\Application\Exceptions\DepartmentNameAlreadyUsed;
use Afree\Hr\Application\Exceptions\TeamMemberAlreadyExists;
use Afree\Hr\Application\Exceptions\TeamMemberNotFound;
use Afree\Hr\Application\Exceptions\TeamNameAlreadyUsed;
use Afree\Hr\Application\Exceptions\TeamNotFound;
use Afree\Hr\Application\Exceptions\UserNotInOrganization;
use Afree\Hr\Contracts\Exceptions\DepartmentDeleted;
use Afree\Hr\Contracts\Exceptions\DepartmentNotFound;
use Afree\Hr\Domain\Exceptions\DepartmentRuleViolation;
use Afree\Hr\Domain\Exceptions\TeamRuleViolation;
use Throwable;

/**
 * Concepts POO / PHP utilisés :
 * - match (true) avec instanceof : choisit la ligne selon le type de l'erreur.
 * - Valeur de retour nullable : null veut dire « ce n'est pas une erreur métier du module ».
 *
 * Traduit une erreur métier du module en code HTTP et en code d'erreur hr.motif.
 * Les contrôleurs n'ont ainsi aucune règle à connaître : ils laissent ce fichier décider.
 */
final class DomainErrorMapper
{
    /** @return array{0: int, 1: string}|null [code HTTP, code d'erreur hr.motif] */
    public static function map(Throwable $error): ?array
    {
        return match (true) {
            $error instanceof DepartmentNotFound => [404, DepartmentNotFound::CODE],
            $error instanceof TeamNotFound => [404, TeamNotFound::CODE],
            $error instanceof TeamMemberNotFound => [404, TeamMemberNotFound::CODE],
            $error instanceof DepartmentNameAlreadyUsed => [409, DepartmentNameAlreadyUsed::CODE],
            $error instanceof TeamNameAlreadyUsed => [409, TeamNameAlreadyUsed::CODE],
            $error instanceof TeamMemberAlreadyExists => [409, TeamMemberAlreadyExists::CODE],
            $error instanceof DepartmentDeleted => [409, DepartmentDeleted::CODE],
            $error instanceof UserNotInOrganization => [422, UserNotInOrganization::CODE],
            $error instanceof DepartmentRuleViolation => [
                $error->errorCode() === 'hr.department_already_deleted' ? 409 : 422,
                $error->errorCode(),
            ],
            $error instanceof TeamRuleViolation => [422, $error->errorCode()],
            default => null,
        };
    }
}