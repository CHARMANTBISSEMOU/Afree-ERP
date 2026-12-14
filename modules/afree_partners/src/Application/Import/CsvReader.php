<?php

declare(strict_types=1);

namespace Afree\Partners\Application\Import;

/**
 * Tâche D1 : lecteur du fichier CSV d'import (format décrit dans docs/import-csv.md).
 * Aucune base de données : le lecteur lit, nettoie et contrôle la structure ; la validation métier est faite à l'import (D3).
 *
 * Concepts POO / PHP utilisés :
 * - Constantes de classe : limites du format (taille, lignes, colonnes) définies une seule fois.
 * - Méthodes statiques d'aide privées : découpage du travail en petites étapes testables.
 * - Flux (fopen / fgets) : le fichier est lu ligne par ligne, sans le charger entièrement en mémoire.
 * - Lever une exception (throw) : un fichier invalide est refusé en bloc avec un code d'erreur stable.
 */
final class CsvReader
{
    public const MAX_BYTES = 2 * 1024 * 1024;

    public const MAX_ROWS = 1000;

    /** @var list<string> */
    public const REQUIRED_COLUMNS = ['name', 'is_customer', 'is_supplier'];

    /** @var list<string> */
    public const KNOWN_COLUMNS = ['name', 'kind', 'is_customer', 'is_supplier', 'trade_name', 'tax_id', 'email', 'phone', 'website', 'notes'];

    /** Lit un fichier du disque (fichier téléversé). */
    public function readFile(string $path, ?string $originalName = null): CsvDocument
    {
        if ($originalName !== null && strtolower(pathinfo($originalName, PATHINFO_EXTENSION)) !== 'csv') {
            throw CsvReadException::notCsv();
        }
        $size = @filesize($path);
        if ($size === false) {
            throw CsvReadException::unreadable();
        }
        if ($size > self::MAX_BYTES) {
            throw CsvReadException::tooLarge(self::MAX_BYTES);
        }
        $stream = @fopen($path, 'rb');
        if ($stream === false) {
            throw CsvReadException::unreadable();
        }

        try {
            return $this->readStream($stream);
        } finally {
            fclose($stream);
        }
    }

    /** Lit un texte CSV déjà en mémoire (tests, aperçu). */
    public function readString(string $content): CsvDocument
    {
        if (strlen($content) > self::MAX_BYTES) {
            throw CsvReadException::tooLarge(self::MAX_BYTES);
        }
        $stream = fopen('php://temp', 'r+b');
        fwrite($stream, $content);
        rewind($stream);

        try {
            return $this->readStream($stream);
        } finally {
            fclose($stream);
        }
    }

    /** @param resource $stream */
    private function readStream($stream): CsvDocument
    {
        // BOM UTF-8 (EF BB BF) ajouté par Excel : on le saute pour ne pas coller « \ufeff » au nom de la 1re colonne.
        if (fread($stream, 3) !== "\xEF\xBB\xBF") {
            rewind($stream);
        }

        $firstLine = fgets($stream);
        if ($firstLine === false || trim($firstLine) === '') {
            throw CsvReadException::empty();
        }
        $separator = self::detectSeparator($firstLine);
        $line = 0;
        $headers = self::normalizeHeaders($this->readRecord($stream, $separator, $line, $firstLine) ?? []);
        $this->assertHeaders($headers);

        $rows = [];
        while (true) {
            $recordLine = $line + 1;
            $record = $this->readRecord($stream, $separator, $line);
            if ($record === null) {
                break;
            }
            if ($record === [null]) {
                continue;
            }
            if (count($rows) >= self::MAX_ROWS) {
                throw CsvReadException::tooManyRows(self::MAX_ROWS);
            }
            $rows[] = $this->buildRow($recordLine, $headers, $record);
        }
        if ($rows === []) {
            throw CsvReadException::empty();
        }

        return new CsvDocument($headers, $rows, $separator);
    }

    /**
     * Contrôle les guillemets avant décodage : str_getcsv tolère une cellule non fermée.
     *
     * @param  resource  $stream
     * @return list<?string>|null
     */
    private function readRecord($stream, string $separator, int &$line, ?string $firstLine = null): ?array
    {
        $record = '';
        $atFieldStart = true;
        $openedAt = null;
        $closedQuote = false;

        while (($physicalLine = $firstLine ?? fgets($stream)) !== false) {
            $firstLine = null;
            $line++;
            if (! mb_check_encoding($physicalLine, 'UTF-8')) {
                throw CsvReadException::invalidEncoding($line);
            }

            $record .= $physicalLine;
            $content = rtrim($physicalLine, "\r\n");
            for ($i = 0, $length = strlen($content); $i < $length; $i++) {
                $char = $content[$i];
                if ($openedAt !== null) {
                    if ($char === '"') {
                        if (($content[$i + 1] ?? null) === '"') {
                            $i++;
                        } else {
                            $openedAt = null;
                            $closedQuote = true;
                        }
                    }

                    continue;
                }

                if ($char === $separator) {
                    $atFieldStart = true;
                    $closedQuote = false;
                } elseif ($char === '"' && $atFieldStart && ! $closedQuote) {
                    $openedAt = $line;
                    $atFieldStart = false;
                } elseif ($char !== ' ' && $char !== "\t") {
                    if ($closedQuote || $char === '"') {
                        throw CsvReadException::invalidQuoting($line);
                    }
                    $atFieldStart = false;
                }
            }

            if ($openedAt === null) {
                return str_getcsv(rtrim($record, "\r\n"), $separator, '"', '');
            }
        }

        if ($openedAt !== null) {
            throw CsvReadException::invalidQuoting($openedAt, unclosed: true);
        }
        if (! feof($stream)) {
            throw CsvReadException::unreadable();
        }

        return null;
    }

    /** Le séparateur le plus fréquent de l'en-tête gagne : « ; » (Excel français) ou « , ». */
    private static function detectSeparator(string $headerLine): string
    {
        return substr_count($headerLine, ';') >= substr_count($headerLine, ',') && str_contains($headerLine, ';') ? ';' : ',';
    }

    /**
     * @param  list<?string>  $cells
     * @return list<string>
     */
    private static function normalizeHeaders(array $cells): array
    {
        return array_map(static fn (?string $cell): string => mb_strtolower(trim((string) $cell)), $cells);
    }

    /** @param list<string> $headers */
    private function assertHeaders(array $headers): void
    {
        $counts = array_count_values(array_filter($headers, static fn (string $h): bool => $h !== ''));
        $duplicates = array_keys(array_filter($counts, static fn (int $n): bool => $n > 1));
        if ($duplicates !== []) {
            throw CsvReadException::duplicateColumns($duplicates);
        }
        $missing = array_values(array_diff(self::REQUIRED_COLUMNS, $headers));
        if ($missing !== []) {
            throw CsvReadException::missingColumns($missing);
        }
    }

    /**
     * @param  list<string>  $headers
     * @param  list<?string>  $record
     */
    private function buildRow(int $line, array $headers, array $record): CsvRow
    {
        $problem = null;
        if (count($record) !== count($headers)) {
            $problem = 'partners.import.column_count';
        }
        $values = [];
        foreach ($headers as $index => $header) {
            // Colonnes inconnues ou sans nom : ignorées (le modèle peut évoluer sans casser les anciens fichiers).
            if (! in_array($header, self::KNOWN_COLUMNS, true)) {
                continue;
            }
            $values[$header] = trim((string) ($record[$index] ?? ''));
        }

        return new CsvRow($line, $values, $problem);
    }
}
