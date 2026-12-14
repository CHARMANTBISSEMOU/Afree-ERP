<?php

declare(strict_types=1);

namespace Afree\Partners\Application\Import;

/**
 * Un motif de refus ou de mise de côté d'une ligne du fichier.
 *
 * Concepts POO / PHP utilisés :
 * - final readonly class : petit objet immuable, sans logique.
 * - Paramètre facultatif ($context = null) : une valeur utile au lecteur du rapport (ex. la référence du doublon trouvé).
 */
final readonly class RowError
{
    /**
     * @param  string  $field  colonne concernée (name, email…) ou « row » / « roles » pour la ligne entière
     * @param  string  $code  code stable, traduit dans le rapport (required, too_long, duplicate_tax_id, possible_duplicate…)
     */
    public function __construct(
        public string $field,
        public string $code,
        public ?string $context = null,
    ) {}
}
