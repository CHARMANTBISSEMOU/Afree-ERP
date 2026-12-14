<?php

declare(strict_types=1);

namespace Afree\Partners\Application\Csv;

/**
 * Neutralise les cellules qu'Excel prendrait pour une formule (injection CSV) : =, +, -, @, tabulation, retour chariot.
 * Utilisé pour tout fichier CSV que le module produit (fichier d'erreurs de l'import, export D4).
 *
 * Concepts POO / PHP utilisés :
 * - Classe utilitaire finale : une seule méthode statique pure, sans état.
 * - str_contains / in_array : on teste le premier caractère de la cellule.
 */
final class CsvCellSanitizer
{
    private const DANGEROUS_FIRST_CHARS = ['=', '+', '-', '@', "\t", "\r"];

    /** Préfixe la cellule d'une apostrophe : Excel l'affiche comme du texte et ne l'exécute pas. */
    public static function neutralize(string $value): string
    {
        if ($value !== '' && in_array($value[0], self::DANGEROUS_FIRST_CHARS, true)) {
            return "'".$value;
        }

        return $value;
    }
}
