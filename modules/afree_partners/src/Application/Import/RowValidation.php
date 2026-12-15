<?php

declare(strict_types=1);

namespace Afree\Partners\Application\Import;

use Afree\Partners\Application\Partner\PartnerInput;

/**
 * Résultat du contrôle d'une ligne : une saisie prête à créer, ou la liste des erreurs.
 *
 * Concepts POO / PHP utilisés :
 * - final readonly class + méthodes de fabrique statiques (valid(), invalid()) : un seul des deux cas est possible, jamais les deux.
 * - Constructeur privé : on ne peut créer l'objet que par les fabriques.
 */
final readonly class RowValidation
{
    /** @param list<RowError> $errors */
    private function __construct(
        public ?PartnerInput $input,
        public array $errors,
    ) {}

    public static function valid(PartnerInput $input): self
    {
        return new self($input, []);
    }

    /** @param list<RowError> $errors */
    public static function invalid(array $errors): self
    {
        return new self(null, $errors);
    }

    public function isValid(): bool
    {
        return $this->input !== null;
    }
}
