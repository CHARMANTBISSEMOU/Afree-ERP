<?php

declare(strict_types=1);

namespace Afree\Partners\Contracts\Dto;

/** Condition de paiement. */
final readonly class PaymentTermSummary
{
    public function __construct(
        public string $id,
        public string $code,
        public string $label,
        public int $days,
    ) {}
}
