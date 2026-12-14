<?php

declare(strict_types=1);

namespace Afree\Reporting\Domain\Report;

/**
 * Protège les cellules texte exportées en CSV contre l'injection de formules tableur (cahier des charges §3).
 *
 * Un tableur (Excel, LibreOffice Calc, Google Sheets) peut exécuter une cellule commençant par
 * =, +, -, @, tabulation ou retour chariot comme une formule. On neutralise ces préfixes avec
 * une apostrophe simple ('), même si des espaces précèdent le caractère déclencheur.
 */
final class CsvFormulaSanitizer
{
    /** @var list<string> */
    private const DANGEROUS_PREFIXES = ['=', '+', '-', '@', "\t", "\r", "\n"];

    public static function sanitize(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        $text = (string) $value;
        if ($text === '') {
            return '';
        }

        $trimmedLeft = ltrim($text, " \0\x0B");
        if ($trimmedLeft !== '' && in_array($trimmedLeft[0], self::DANGEROUS_PREFIXES, true)) {
            return "'".$text;
        }

        if (in_array($text[0], self::DANGEROUS_PREFIXES, true)) {
            return "'".$text;
        }

        return $text;
    }

    /**
     * @param  list<mixed>  $row
     * @return list<string>
     */
    public static function sanitizeRow(array $row): array
    {
        return array_map(static fn (mixed $cell): string => self::sanitize($cell), $row);
    }
}
