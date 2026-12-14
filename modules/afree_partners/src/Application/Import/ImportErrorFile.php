<?php

declare(strict_types=1);

namespace Afree\Partners\Application\Import;

use Afree\Partners\Application\Csv\CsvCellSanitizer;
use Illuminate\Support\Facades\Lang;

/**
 * Tâche D3 : fichier CSV des lignes mises de côté ou refusées, avec le motif en clair (langue de l'utilisateur).
 * Réservé à l'auteur de l'import. Les cellules dangereuses pour Excel sont neutralisées.
 *
 * Concepts POO / PHP utilisés :
 * - Flux en mémoire (php://temp) et fputcsv : écrit un CSV correct (guillemets, séparateurs) sans fichier sur le disque.
 * - Traductions avec repli : on cherche « champ.code », puis « code », puis on affiche le code tel quel.
 * - BOM UTF-8 : octets EF BB BF en tête pour qu'Excel ouvre les accents correctement.
 */
final class ImportErrorFile
{
    /** @return ?string le contenu du fichier, ou null s'il n'y a aucune ligne à signaler */
    public function build(ImportReport $report): ?string
    {
        $problems = array_filter($report->rows, static fn (ImportRowOutcome $row): bool => $row->status !== ImportRowOutcome::CREATED);
        if ($problems === []) {
            return null;
        }

        $stream = fopen('php://temp', 'r+b');
        fwrite($stream, "\xEF\xBB\xBF");
        $this->put($stream, array_map(static fn (string $key): string => __('partners::import.columns.'.$key), ['line', 'name', 'status', 'reason']));
        foreach ($problems as $row) {
            $this->put($stream, [
                (string) $row->line,
                CsvCellSanitizer::neutralize($row->name),
                __('partners::import.status.'.$row->status),
                CsvCellSanitizer::neutralize(implode(' | ', array_map($this->describe(...), $row->errors))),
            ]);
        }
        rewind($stream);
        $csv = (string) stream_get_contents($stream);
        fclose($stream);

        return $csv;
    }

    /** @param resource $stream @param list<string> $cells */
    private function put($stream, array $cells): void
    {
        fputcsv($stream, $cells, ';', '"', '');
    }

    private function describe(RowError $error): string
    {
        $message = $this->translate($error);
        if ($error->field === 'row') {
            return $message;
        }

        return __('partners::import.fields.'.$error->field).' : '.$message;
    }

    private function translate(RowError $error): string
    {
        $replace = ['context' => (string) $error->context];
        foreach (['partners::import.errors.'.$error->field.'.'.$error->code, 'partners::import.errors.'.$error->code] as $key) {
            if (Lang::has($key)) {
                return __($key, $replace);
            }
        }

        return $error->code;
    }
}
