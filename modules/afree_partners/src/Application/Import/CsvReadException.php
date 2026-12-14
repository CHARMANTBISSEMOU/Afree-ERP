<?php

declare(strict_types=1);

namespace Afree\Partners\Application\Import;

use RuntimeException;

/**
 * Fichier CSV refusé en bloc (taille, format, colonnes) : aucune ligne n'est importée.
 *
 * Concepts POO / PHP utilisés :
 * - Héritage d'exception : étend RuntimeException (erreur détectée à l'exécution, ici à cause du fichier fourni).
 * - Constructeur privé + méthodes de fabrique statiques : chaque cas d'erreur a un nom clair (tooLarge(), missingColumns()…).
 * - Propriété publique readonly : le code d'erreur stable (partners.import.…) sert à l'API et aux traductions.
 */
final class CsvReadException extends RuntimeException
{
    private function __construct(public readonly string $errorCode, string $message)
    {
        parent::__construct($message);
    }

    public static function notCsv(): self
    {
        return new self('partners.import.not_csv', 'Le fichier doit avoir l\'extension .csv.');
    }

    public static function tooLarge(int $maxBytes): self
    {
        return new self('partners.import.file_too_large', sprintf('Le fichier dépasse %d Mo.', intdiv($maxBytes, 1024 * 1024)));
    }

    public static function tooManyRows(int $maxRows): self
    {
        return new self('partners.import.too_many_rows', sprintf('Le fichier dépasse %d lignes de données.', $maxRows));
    }

    public static function empty(): self
    {
        return new self('partners.import.empty_file', 'Le fichier ne contient aucune ligne de données.');
    }

    public static function invalidEncoding(int $line): self
    {
        return new self('partners.import.invalid_encoding', sprintf('Ligne %d : le fichier doit être encodé en UTF-8.', $line));
    }

    public static function invalidQuoting(int $line, bool $unclosed = false): self
    {
        $message = $unclosed ? 'une cellule ouverte par un guillemet n’est pas refermée.' : 'les guillemets de la cellule ne respectent pas le format CSV.';

        return new self('partners.import.invalid_quoting', sprintf('Ligne %d : %s', $line, $message));
    }

    /** @param list<string> $columns */
    public static function missingColumns(array $columns): self
    {
        return new self('partners.import.missing_columns', 'Colonnes obligatoires absentes : '.implode(', ', $columns).'.');
    }

    /** @param list<string> $columns */
    public static function duplicateColumns(array $columns): self
    {
        return new self('partners.import.duplicate_columns', 'Colonnes en double : '.implode(', ', $columns).'.');
    }

    public static function unreadable(): self
    {
        return new self('partners.import.unreadable', 'Le fichier est illisible.');
    }
}
