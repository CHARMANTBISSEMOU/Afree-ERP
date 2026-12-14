<?php

declare(strict_types=1);

namespace Afree\Partners\Application\Import;

use Afree\Partners\Application\Partner\Actor;
use Afree\Partners\Domain\Import\PartnerImport;

/**
 * Tâche D3 : tient le journal partners_imports. open() avant le traitement (pour connaître l'identifiant du fichier),
 * close() après, avec les totaux du rapport. Aucune donnée personnelle n'est écrite dans le journal.
 *
 * Concepts POO / PHP utilisés :
 * - Responsabilité unique : cette classe ne fait que lire et écrire le journal, elle ne traite aucune ligne.
 * - basename() et mb_substr() : le nom de fichier est réduit à son nom (sans chemin) et limité à 190 caractères.
 * - Opérateur ternaire sur un booléen : un aperçu reste « previewed », un vrai import devient « completed ».
 */
final class ImportJournal
{
    public function open(Actor $actor, string $fileName): PartnerImport
    {
        $import = new PartnerImport;
        $import->organization_id = $actor->organizationId;
        $import->user_id = $actor->userId;
        $import->file_name = mb_substr(basename(str_replace('\\', '/', $fileName)), 0, 190);
        $import->total_rows = 0;
        $import->created_rows = 0;
        $import->skipped_rows = 0;
        $import->failed_rows = 0;
        $import->status = PartnerImport::PREVIEWED;
        $import->save();

        return $import;
    }

    public function close(PartnerImport $import, ImportReport $report): void
    {
        $import->total_rows = $report->total();
        $import->created_rows = $report->created();
        $import->skipped_rows = $report->skipped();
        $import->failed_rows = $report->failed();
        $import->status = $report->dryRun ? PartnerImport::PREVIEWED : PartnerImport::COMPLETED;
        $import->save();
    }
}
