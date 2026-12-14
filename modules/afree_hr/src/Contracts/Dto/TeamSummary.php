<?php

declare(strict_types=1);

namespace Afree\Hr\Contracts\Dto;

/**
 * Concepts POO / PHP utilisés :
 * - DTO (objet de transfert) : une copie immuable des données utiles d'une équipe.
 *   Les autres modules ne voient jamais le modèle Eloquent.
 * - Propriétés readonly : les valeurs ne changent plus après la création de l'objet.
 *
 * Résumé d'une équipe, pour la lecture.
 */
final class TeamSummary
{
    public function __construct(
        public readonly string $id,
        public readonly string $departmentId,
        public readonly string $name,
        public readonly ?string $description,
        public readonly ?int $leadUserId,
    ) {
    }
}