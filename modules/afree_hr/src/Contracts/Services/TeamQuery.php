<?php

declare(strict_types=1);

namespace Afree\Hr\Contracts\Services;

use Afree\Hr\Contracts\Dto\TeamSummary;

/**
 * Concepts POO / PHP utilisés :
 * - Interface : un contrat sans code. Les autres modules dépendent de ce contrat,
 *   jamais de la classe qui l'implémente ni de nos tables.
 * - Annotation @return list<...> : elle documente le type des éléments de la liste.
 *
 * Lecture des équipes. Chaque appel est limité à une organisation.
 */
interface TeamQuery
{
    public function findById(string $organizationId, string $id): ?TeamSummary;

    /**
     * Équipes triées par nom, éventuellement limitées à un département.
     *
     * @return list<TeamSummary>
     */
    public function list(string $organizationId, ?string $departmentId = null): array;
}