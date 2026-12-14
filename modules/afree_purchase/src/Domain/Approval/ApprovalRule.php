<?php

declare(strict_types=1);

namespace Afree\Purchase\Domain\Approval;

use Afree\Purchase\Domain\Money\DecimalMath;

final class ApprovalRule
{
    public function __construct(
        public readonly string ,
        public readonly string ,
        public readonly string ,
        public readonly string ,
        public readonly ?string ,
        public readonly string ,
        public readonly int ,
        public readonly bool  = true,
    ) {}

    public function appliesTo(string , string , int  = 2): bool
    {
        if (!->isActive || strtoupper(->currency) !== strtoupper()) {
            return false;
        }

        if (DecimalMath::compareDecimal(, ->minAmount, ) < 0) {
            return false;
        }

        if (->maxAmount !== null && DecimalMath::compareDecimal(, ->maxAmount, ) > 0) {
            return false;
        }

        return true;
    }
}