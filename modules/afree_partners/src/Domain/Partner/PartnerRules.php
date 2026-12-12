<?php

declare(strict_types=1);

namespace Afree\Partners\Domain\Partner;

/**
 * Règles métier pures, sans base de données : testables en unitaire.
 *
 * Concepts POO / PHP utilisés :
 * - Classe utilitaire de domaine : uniquement des méthodes statiques pures (même entrée, même sortie, pas de base de données), donc faciles à tester en unitaire.
 * - Types nullables (?string) : le paramètre ou le retour peut valoir null.
 * - Fonctions multi-octets (mb_strtoupper) : mettent correctement en majuscules les lettres accentuées (é -> É), ce que strtoupper ne fait pas.
 * - Lever une exception (throw) : signale une règle violée et interrompt le traitement ; l'appelant décide quoi répondre.
 */
final class PartnerRules
{
    /**
     * Identifiant fiscal : espaces de début et de fin retirés, majuscules, vide => NULL.
     * La comparaison des doublons se fait toujours sur la valeur normalisée.
     */
    public static function normalizeTaxId(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = mb_strtoupper(trim($value));

        return $value === '' ? null : $value;
    }

    /** Au moins un rôle (client ou fournisseur) : même règle que la contrainte CHECK PostgreSQL. */
    public static function assertHasRole(bool $isCustomer, bool $isSupplier): void
    {
        if (! $isCustomer && ! $isSupplier) {
            throw PartnerRuleViolation::noRole();
        }
    }

    /** @return list<string> */
    public static function roles(bool $isCustomer, bool $isSupplier): array
    {
        return array_values(array_filter([
            $isCustomer ? 'customer' : null,
            $isSupplier ? 'supplier' : null,
        ]));
    }

    /** Préfixe de la référence : CLI pour un client (ou mixte), FRN pour un fournisseur seul. */
    public static function referencePrefix(bool $isCustomer, bool $isSupplier): string
    {
        self::assertHasRole($isCustomer, $isSupplier);
        $prefixes = config('partners.reference_prefixes', ['customer' => 'CLI', 'supplier' => 'FRN']);

        return $isCustomer ? $prefixes['customer'] : $prefixes['supplier'];
    }

    public static function formatReference(string $prefix, int $year, int $number): string
    {
        return sprintf('%s-%04d-%04d', $prefix, $year, $number);
    }
}
