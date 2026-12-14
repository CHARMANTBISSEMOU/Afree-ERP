<?php

declare(strict_types=1);

namespace Afree\Partners\Application\Import;

/**
 * Une ligne de données lue, avant toute validation métier.
 *
 * Concepts POO / PHP utilisés :
 * - DTO immuable (final readonly class) : objet de transport sans logique, non modifiable après création.
 * - Promotion de propriétés du constructeur : les paramètres déclarés public deviennent directement des propriétés.
 * - Type nullable (?string) : $problem vaut null quand la ligne est structurellement correcte.
 */
final readonly class CsvRow
{
    /**
     * @param  int  $line  numéro de ligne affiché dans le rapport (l'en-tête est la ligne 1)
     * @param  array<string, string>  $values  colonne => valeur nettoyée (jamais null)
     * @param  ?string  $problem  anomalie de structure (nombre de colonnes), sinon null
     */
    public function __construct(
        public int $line,
        public array $values,
        public ?string $problem = null,
    ) {}

    public function get(string $column): string
    {
        return $this->values[$column] ?? '';
    }
}
