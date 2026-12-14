<?php

declare(strict_types=1);

namespace Afree\Hr\Domain;

/**
 * Concepts POO / PHP utilisés :
 * - Interface : un contrat sans code. Le service dépend de ce contrat, jamais de la base de données.
 *   Les tests utilisent une version en mémoire, et l'application utilisera une version qui lit les tables hr_.
 *
 * Accès aux équipes. Chaque appel est limité à une organisation.
 */
interface TeamRepository
{
    public function find(string $organizationId, string $id): ?Team;

    /**
     * Cherche, dans un département, une équipe dont le nom, sans tenir compte de la casse,
     * est identique à $nameKey (voir Team::nameKey()).
     * $exceptId permet d'ignorer l'équipe en cours de modification.
     */
    public function findByNameKey(
        string $organizationId,
        string $departmentId,
        string $nameKey,
        ?string $exceptId = null,
    ): ?Team;

    /** Crée ou met à jour l'équipe. */
    public function save(Team $team): void;

    /** Supprime l'équipe pour de bon. */
    public function remove(Team $team): void;
}