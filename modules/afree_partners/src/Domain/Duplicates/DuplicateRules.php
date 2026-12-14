<?php

declare(strict_types=1);

namespace Afree\Partners\Domain\Duplicates;

/**
 * Tâche D2 : règles pures de rapprochement (e-mail, téléphone, nom), sans base de données.
 * Une ressemblance donne seulement une alerte : le refus du doublon fiscal reste dans CreatePartner (A3).
 *
 * Concepts POO / PHP utilisés :
 * - Classe utilitaire finale : uniquement des méthodes statiques pures, faciles à tester en unitaire.
 * - Constantes de classe (STOP_WORDS, LEGAL_FORMS, ACCENTS) : listes fixes, écrites une seule fois.
 * - Fonctions de chaînes de PHP : mb_strtolower (minuscules accentuées), strtr (remplacement multiple), levenshtein (nombre de modifications entre deux textes).
 * - Types nullables (?string) : une coordonnée absente donne null, jamais une chaîne vide.
 */
final class DuplicateRules
{
    /** Mots sans valeur pour reconnaître une société. */
    private const STOP_WORDS = ['le', 'la', 'les', 'l', 'de', 'du', 'des', 'd', 'et', 'and', 'the', 'of'];

    /** Formes juridiques : « Papeterie Centrale SARL » et « Papeterie Centrale » sont la même société. */
    private const LEGAL_FORMS = ['sarl', 'sa', 'sas', 'sasu', 'ets', 'etablissements', 'ste', 'societe', 'cie', 'ltd', 'llc', 'inc', 'gie', 'sci'];

    private const ACCENTS = [
        'à' => 'a', 'â' => 'a', 'ä' => 'a', 'á' => 'a', 'ã' => 'a', 'å' => 'a',
        'ç' => 'c',
        'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
        'î' => 'i', 'ï' => 'i', 'í' => 'i', 'ì' => 'i',
        'ô' => 'o', 'ö' => 'o', 'ó' => 'o', 'ò' => 'o', 'õ' => 'o',
        'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ú' => 'u',
        'ÿ' => 'y', 'ý' => 'y', 'ñ' => 'n', 'œ' => 'oe', 'æ' => 'ae',
    ];

    /** Longueur minimale (après nettoyage) pour comparer deux noms de façon approximative. */
    public const MIN_FUZZY_LENGTH = 5;

    /** Nombre maximal de lettres de différence toléré. */
    public const MAX_DISTANCE = 3;

    public static function normalizeEmail(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = mb_strtolower(trim($value));

        return $value === '' ? null : $value;
    }

    /**
     * Clé de comparaison d'un téléphone : seuls les chiffres comptent, l'indicatif international est ignoré.
     * « +237 600 00 00 01 », « 00237600000001 » et « 600000001 » donnent la même clé.
     * Moins de 6 chiffres : trop court pour comparer, on renvoie null.
     */
    public static function phoneKey(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $digits = (string) preg_replace('/\D+/', '', $value);
        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }
        if (strlen($digits) >= 9) {
            return substr($digits, -9);
        }

        return strlen($digits) >= 6 ? $digits : null;
    }

    /** Nom nettoyé : minuscules, sans accents ni ponctuation, sans mots vides ni forme juridique. Vide si rien d'exploitable. */
    public static function normalizeName(?string $value): string
    {
        if ($value === null) {
            return '';
        }
        // Les points sont supprimés (pas remplacés par un espace) : « S.A. » devient « sa ».
        $text = str_replace('.', '', strtr(mb_strtolower(trim($value)), self::ACCENTS));
        $tokens = preg_split('/[^a-z0-9]+/', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $kept = array_values(array_filter(
            $tokens,
            static fn (string $token): bool => ! in_array($token, self::STOP_WORDS, true) && ! in_array($token, self::LEGAL_FORMS, true),
        ));

        // Un nom fait seulement de mots vides (« La SA ») reste comparable tel quel.
        return implode(' ', $kept !== [] ? $kept : $tokens);
    }

    /** Mêmes mots dans un autre ordre : « Ngono Marie » et « Marie Ngono ». */
    public static function sortedTokens(string $normalizedName): string
    {
        $tokens = explode(' ', $normalizedName);
        sort($tokens);

        return implode(' ', $tokens);
    }

    /** Écart toléré selon la longueur : 1 lettre jusqu'à 15 caractères, puis 2, puis 3 au plus. */
    public static function allowedDistance(int $length): int
    {
        return min(self::MAX_DISTANCE, max(1, intdiv($length, 8)));
    }

    /** Compare deux noms DÉJÀ normalisés avec normalizeName(). */
    public static function namesAreClose(string $a, string $b): bool
    {
        if ($a === '' || $b === '') {
            return false;
        }
        if ($a === $b || self::sortedTokens($a) === self::sortedTokens($b)) {
            return true;
        }
        $lengthA = strlen($a);
        $lengthB = strlen($b);
        if (min($lengthA, $lengthB) < self::MIN_FUZZY_LENGTH) {
            return false;
        }
        $allowed = self::allowedDistance(max($lengthA, $lengthB));
        if (abs($lengthA - $lengthB) > $allowed) {
            return false;
        }

        return levenshtein($a, $b) <= $allowed;
    }
}
