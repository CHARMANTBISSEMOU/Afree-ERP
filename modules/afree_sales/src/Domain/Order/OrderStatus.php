<?php
declare(strict_types=1);

namespace Afree\Sales\Domain\Order;

enum OrderStatus: string
{
    case Draft = 'draft';
    case Validated = 'validated';
    case PartiallyDelivered = 'partially_delivered';
    case Delivered = 'delivered';
    case Cancelled = 'cancelled';

    /** @return list<self> */
    public function allowedNext(): array
    {
        return match ($this) {
            self::Draft => [self::Validated, self::Cancelled],
            self::Validated => [self::PartiallyDelivered, self::Delivered, self::Cancelled],
            self::PartiallyDelivered => [self::PartiallyDelivered, self::Delivered, self::Cancelled],
            self::Delivered, self::Cancelled => [],
        };
    }

    public function isFinal(): bool
    {
        return $this->allowedNext() === [];
    }

    public function isLocked(): bool
    {
        return $this !== self::Draft;
    }
}
