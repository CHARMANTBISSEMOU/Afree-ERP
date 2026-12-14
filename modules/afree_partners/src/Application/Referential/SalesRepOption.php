<?php

declare(strict_types=1);

namespace Afree\Partners\Application\Referential;

/**
 * Représentation immuable d'un utilisateur éligible comme responsable commercial (tâche B5).
 */
final readonly class SalesRepOption
{
    public function __construct(
        public int $id,
        public string $name,
        public ?string $email = null,
    ) {}
}
