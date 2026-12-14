<?php

declare(strict_types=1);

namespace Afree\Partners\Application\Import;

use Afree\Partners\Domain\Import\PartnerImport;

/**
 * Ce que renvoie un aperçu ou un import : l'entrée du journal, le rapport ligne par ligne et la présence d'un fichier d'erreurs.
 *
 * Concepts POO / PHP utilisés :
 * - final readonly class : objet de transport immuable entre le cas d'usage et le contrôleur.
 */
final readonly class ImportResult
{
    public function __construct(
        public PartnerImport $import,
        public ImportReport $report,
        public bool $hasErrorFile,
    ) {}
}
