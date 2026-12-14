<?php

declare(strict_types=1);

namespace Afree\Partners\Application\Import;

/**
 * Résultat de la lecture : colonnes reconnues et lignes de données.
 *
 * Concepts POO / PHP utilisés :
 * - final readonly class : objet immuable, produit une seule fois par le lecteur.
 * - Annotations PHPDoc génériques (list<CsvRow>) : précisent le contenu des tableaux, que PHP ne type pas.
 */
final readonly class CsvDocument
{
    /**
     * @param  list<string>  $headers  noms de colonnes normalisés (minuscules, sans espaces)
     * @param  list<CsvRow>  $rows
     */
    public function __construct(
        public array $headers,
        public array $rows,
        public string $separator,
    ) {}

    public function count(): int
    {
        return count($this->rows);
    }
}
