<?php

declare(strict_types=1);

namespace Afree\Partners\Application\Import;

/**
 * Ce qui est arrivé à une ligne : créée, mise de côté (doublon possible) ou refusée (erreur).
 *
 * Concepts POO / PHP utilisés :
 * - final readonly class : ligne de rapport immuable.
 * - Constantes de classe : les trois états ont un nom unique, repris dans le fichier d'erreurs et l'API.
 */
final readonly class ImportRowOutcome
{
    public const CREATED = 'created';

    public const SKIPPED = 'skipped';

    public const FAILED = 'failed';

    /**
     * @param  int  $line  numéro de ligne du fichier (l'en-tête est la ligne 1)
     * @param  list<RowError>  $errors
     * @param  ?string  $reference  référence de la fiche créée (null pour un aperçu)
     */
    public function __construct(
        public int $line,
        public string $name,
        public string $status,
        public array $errors = [],
        public ?string $reference = null,
    ) {}
}
