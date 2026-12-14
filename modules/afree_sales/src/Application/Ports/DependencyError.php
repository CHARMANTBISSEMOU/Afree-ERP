<?php

declare(strict_types=1);

namespace Afree\Sales\Application\Ports;

use RuntimeException;

/** Refus typé d'un module voisin, par exemple inventory.insufficient_stock. */
final class DependencyError extends RuntimeException
{
    public function __construct(public readonly string $errorCode)
    {
        parent::__construct($errorCode);
    }
}
