<?php

declare(strict_types=1);

namespace Afree\Hr\Domain;

/**
 * Concepts POO / PHP utilisés :
 * - Interface : un contrat sans code. Le service dépend de ce contrat, jamais de la base de données.
 *   Les tests utilisent une version en mémoire, et l'application utilisera une version qui lit les tables hr_.
 *
 * Accès aux départements. Chaque appel est limité à une organisation.
 */
interface DepartmentRepository
{
    /** Renvoie aussi un département supprimé. */
    public function find(string $organizationId, string $id): ?Department;

    /**
     * Cherche un département non supprimé dont le nom, sans tenir compte de la casse,
     * est identique à $nameKey (voir Department::nameKey()).
     * $exceptId permet d'ignorer le département en cours de modification.
     */
    public function findActiveByNameKey(string $organizationId, string $nameKey, ?string $exceptId = null): ?Department;

    /** Crée ou met à jour le département. */
    public function save(Department $department): void;
}