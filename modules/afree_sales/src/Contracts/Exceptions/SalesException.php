<?php

declare(strict_types=1);

namespace Afree\Sales\Contracts\Exceptions;

use RuntimeException;

/** Erreur publique : errorCode = sales.not_found ou sales.conflict. */
final class SalesException extends RuntimeException
{
    private function __construct(public readonly string $errorCode, string $message)
    {
        parent::__construct($message);
    }

    public static function notFound(): self
    {
        return new self('sales.not_found', 'Document de vente introuvable.');
    }

    public static function conflict(string $reason): self
    {
        return new self('sales.conflict', $reason);
    }
}
