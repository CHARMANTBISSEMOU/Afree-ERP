<?php

declare(strict_types=1);

namespace Afree\Sales\Stock\Exceptions;

final class InsufficientStockException extends StockBridgeException
{
    public function __construct(
        public readonly string $productRef,
        public readonly float $requested,
        public readonly float $available,
    ) {
        parent::__construct(sprintf(
            'Stock insuffisant pour l’article %s : demandé %.2f, disponible %.2f.',
            $productRef,
            $requested,
            $available,
        ));
    }
}
