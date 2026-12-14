<?php

declare(strict_types=1);

namespace Afree\Partners\Application\Import;

use Afree\Partners\Application\Partner\Actor;
use Afree\Partners\Domain\Import\PartnerImport;

/**
 * Tâche D3 : cas d'usage de l'import, dans l'ordre : lire le fichier, ouvrir le journal, garder le fichier en privé,
 * traiter les lignes, fermer le journal, écrire le fichier d'erreurs.
 * upload() sert à l'aperçu comme à l'import direct ; confirm() importe pour de bon un aperçu déjà fait (fichier gardé).
 *
 * Concepts POO / PHP utilisés :
 * - Façade d'application : un seul objet orchestre cinq collaborateurs (lecteur, journal, importeur, fichiers, fichier d'erreurs) injectés par le constructeur.
 * - Méthode privée process() partagée : upload() et confirm() ne dupliquent pas la fin du traitement.
 * - Ordre des opérations : le fichier est lu AVANT d'ouvrir le journal, donc un fichier refusé en bloc ne laisse aucune trace.
 */
final class RunImport
{
    public function __construct(
        private readonly CsvReader $reader,
        private readonly ImportJournal $journal,
        private readonly PartnerImporter $importer,
        private readonly ImportFileStore $files,
        private readonly ImportErrorFile $errorFile,
    ) {}

    /**
     * @param  list<string>  $creatableRoles
     *
     * @throws CsvReadException si le fichier est refusé en bloc
     */
    public function upload(Actor $actor, string $path, string $originalName, array $creatableRoles, bool $dryRun, bool $allowPossibleDuplicates): ImportResult
    {
        $document = $this->reader->readFile($path, $originalName);
        $import = $this->journal->open($actor, $originalName);
        $this->files->put($import, $path);

        return $this->process($import, $actor, $document, $creatableRoles, $dryRun, $allowPossibleDuplicates);
    }

    /**
     * @param  list<string>  $creatableRoles
     *
     * @throws ImportFileMissing si le fichier de l'aperçu a été purgé
     */
    public function confirm(PartnerImport $import, Actor $actor, array $creatableRoles, bool $allowPossibleDuplicates): ImportResult
    {
        $path = $this->files->absolutePath($import);
        if ($path === null) {
            throw new ImportFileMissing;
        }

        return $this->process($import, $actor, $this->reader->readFile($path), $creatableRoles, false, $allowPossibleDuplicates);
    }

    /** @param list<string> $creatableRoles */
    private function process(PartnerImport $import, Actor $actor, CsvDocument $document, array $creatableRoles, bool $dryRun, bool $allowPossibleDuplicates): ImportResult
    {
        $report = $this->importer->import($actor, $document, $creatableRoles, $dryRun, $allowPossibleDuplicates);
        $this->journal->close($import, $report);

        $csv = $this->errorFile->build($report);
        if ($csv === null) {
            $this->files->deleteErrors($import);
        } else {
            $this->files->putErrors($import, $csv);
        }

        return new ImportResult($import, $report, $csv !== null);
    }
}
