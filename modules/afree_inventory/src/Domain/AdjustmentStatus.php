<?php

declare(strict_types=1);

namespace Afree\Inventory\Domain;

enum AdjustmentStatus: string
{
    case Draft = 'draft';
    case Validated = 'validated';
    case Cancelled = 'cancelled';

    public function isEditable(): bool
    {
        return $this === self::Draft;
    }
}