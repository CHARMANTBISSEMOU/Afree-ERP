<?php

declare(strict_types=1);

namespace Afree\Hr\Contracts\Services;

use Afree\Hr\Contracts\Dto\DepartmentSummary;
use Afree\Hr\Contracts\Exceptions\DepartmentDeleted;
use Afree\Hr\Contracts\Exceptions\DepartmentNotFound;

/**
 * Concepts POO / PHP utilisés :
 * - Interface : un contrat sans code. Les autres modules dépendent de ce contrat,
 *   jamais de la classe qui l'implémente ni de nos tables.
 * - Annotations @throws et @return list<...> : elles documentent les erreurs et le type de la liste.
 *
 * Lecture des départements. Chaque appel est limité à une organisation.
 */
interface DepartmentQuery
{
    /** Renvoie aussi un département supprimé, pour afficher d'anciens dossiers. */
    public function findById(string $organizationId, string $id): ?DepartmentSummary;

    /** Vrai seulement si le département existe et n'est pas supprimé. */
    public function exists(string $organizationId, string $id): bool;

    /**
     * À utiliser avant de rattacher quelqu'un à un département.
     *
     * @throws DepartmentNotFound
     * @throws DepartmentDeleted
     */
    public function requireActive(string $organizationId, string $id): DepartmentSummary;

    /**
     * Départements proposés dans les listes de choix, triés par nom.
     * Les départements supprimés n'y figurent pas.
     *
     * @return list<DepartmentSummary>
     */
    public function listActive(string $organizationId): array;
}