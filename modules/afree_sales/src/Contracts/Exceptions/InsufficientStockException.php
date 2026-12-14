<?php

declare(strict_types=1);

namespace Afree\Sales\Contracts\Exceptions;

final class InsufficientStockException extends StockBridgeException
{
    public function __construct(
        public readonly string $productRef,
        public readonly float $requested,
        public readonly float $available,
    ) {
        parent::__construct(sprintf(
            'Stock insuffisant pour l’article %s : demandé %.3f, disponible %.3f.',
            $productRef,
            $requested,
            $available,
        ));
    }
}
