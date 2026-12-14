<?php

declare(strict_types=1);

namespace Afree\Purchase\Domain\Enums;

enum ReceiptStatus: string
{
    case Draft = 'draft';
    case Validated = 'validated';
    case Cancelled = 'cancelled';
}