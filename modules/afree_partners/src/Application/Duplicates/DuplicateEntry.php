<?php

declare(strict_types=1);

namespace Afree\Partners\Application\Duplicates;

use Afree\Partners\Domain\Duplicates\DuplicateRules;

/**
 * Une fiche connue de l'index, avec ses valeurs de comparaison déjà préparées.
 * L'identifiant peut aussi désigner une ligne d'import (« ligne 12 ») pour repérer les doublons à l'intérieur d'un fichier.
 *
 * Concepts POO / PHP utilisés :
 * - final readonly class + fabrique statique make() : l'objet est figé et ses champs de comparaison sont calculés une seule fois.
 */
final readonly class DuplicateEntry
{
    /**
     * @param  list<string>  $roles  'customer' et/ou 'supplier'
     */
    private function __construct(
        public string $id,
        public string $reference,
        public string $name,
        public string $status,
        public array $roles,
        public ?string $email,
        public ?string $phoneKey,
        public string $normalizedName,
    ) {}

    /** @param list<string> $roles */
    public static function make(string $id, string $reference, string $name, string $status, array $roles, ?string $email, ?string $phone): self
    {
        return new self(
            $id,
            $reference,
            $name,
            $status,
            $roles,
            DuplicateRules::normalizeEmail($email),
            DuplicateRules::phoneKey($phone),
            DuplicateRules::normalizeName($name),
        );
    }

    public function isArchived(): bool
    {
        return $this->status === 'archived';
    }
}
