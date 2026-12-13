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
    ): ?AlertCandidate {
        if (! is_numeric($available) || ! is_numeric($threshold)) {
            throw new InvalidArgumentException('Le stock disponible et le seuil doivent être des nombres.');
        }

        if (bccomp($available, $threshold, 3) >= 0) {
            return null;
        }

        return new AlertCandidate(
            self::CODE,
            $organizationId,
            $productId,
            sprintf('Stock bas : %s (%s restants, seuil %s)', $productName, $available, $threshold),
        );
    }
}
