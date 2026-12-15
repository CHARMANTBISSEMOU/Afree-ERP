<?php

declare(strict_types=1);

namespace Afree\Partners\Application\Duplicates;

use Afree\Partners\Domain\Duplicates\DuplicateRules;

/**
 * Ce qu'on compare : un futur tiers (ligne d'import) ou une fiche existante.
 *
 * Concepts POO / PHP utilisés :
 * - final readonly class : objet immuable, créé une fois.
 * - Constructeur privé + fabrique statique of() : seule la fabrique peut créer l'objet, donc les valeurs sont toujours normalisées.
 */
final readonly class DuplicateCandidate
{
    private function __construct(
        public string $normalizedName,
        public ?string $email,
        public ?string $phoneKey,
    ) {}

    public static function of(?string $name, ?string $email, ?string $phone): self
    {
        return new self(
            DuplicateRules::normalizeName($name),
            DuplicateRules::normalizeEmail($email),
            DuplicateRules::phoneKey($phone),
        );
    }
}
