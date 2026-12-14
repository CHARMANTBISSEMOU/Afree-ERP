<?php

declare(strict_types=1);

namespace Afree\Sales\Contracts\Dto;

use InvalidArgumentException;

/** Montants, quantités et taux circulent en chaînes décimales exactes, jamais en float. */
final class Decimal
{
    public static function assert(string ...$values): void
    {
        foreach ($values as $value) {
            if (! preg_match('/^\d+(\.\d{1,4})?$/D', $value)) {
                throw new InvalidArgumentException('Décimal invalide : '.$value);
            }
        }
    }
}
