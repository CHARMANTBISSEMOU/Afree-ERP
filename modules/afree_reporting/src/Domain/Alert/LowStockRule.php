<?php

declare(strict_types=1);

namespace Afree\Reporting\Domain\Alert;

use InvalidArgumentException;

/** Règle « stock sous seuil » : alerte si le disponible est strictement inférieur au seuil. */
final class LowStockRule
{
    public const CODE = 'low_stock';

    public function evaluate(
        string $organizationId,
        string $productId,
        string $productName,
        string $available,
        string $threshold,
        ?string $warehouseId = null,
    ): ?AlertCandidate {
        if (! is_numeric($available) || ! is_numeric($threshold)) {
            throw new InvalidArgumentException('Le stock disponible et le seuil doivent être des nombres.');
        }

        if (bccomp($available, $threshold, 3) >= 0) {
            return null;
        }

        // Les UUID concaténés dépassent la colonne source_id (64 caractères).
        $source = $warehouseId === null ? $productId : hash('sha256', $productId.':'.$warehouseId);
        $message = $warehouseId === null
            ? sprintf('Stock bas : %s (%s restants, seuil %s)', $productName, $available, $threshold)
            : sprintf('Stock bas : %s (%s restants, seuil %s) – entrepôt %s', mb_strimwidth($productName, 0, 100, '…', 'UTF-8'), $available, $threshold, $warehouseId);

        return new AlertCandidate(
            self::CODE,
            $organizationId,
            $source,
            $message,
        );
    }
}
