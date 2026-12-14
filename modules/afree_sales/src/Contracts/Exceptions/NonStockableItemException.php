<?php

declare(strict_types=1);

namespace Afree\Sales\Contracts\Exceptions;

final class NonStockableItemException extends StockBridgeException
{
    public function __construct(public readonly string $productRef)
    {
        parent::__construct(sprintf('L’article %s n’est pas géré en stock.', $productRef));
    }
}
