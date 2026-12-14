<?php

declare(strict_types=1);

namespace Afree\Purchase\Domain\Enums;

enum PurchaseOrderStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case Approved = 'approved';
    case Open = 'open';
    case PartiallyReceived = 'partially_received';
    case Received = 'received';
    case Closed = 'closed';
    case Cancelled = 'cancelled';

    public function canTransitionTo(self ): bool
    {
        return match () {
            self::Draft => in_array(, [self::Submitted, self::Cancelled], true),
            self::Submitted => in_array(, [self::Approved, self::Draft, self::Cancelled], true),
            self::Approved => in_array(, [self::Open, self::Cancelled], true),
            self::Open => in_array(, [self::PartiallyReceived, self::Received, self::Closed, self::Cancelled], true),
            self::PartiallyReceived => in_array(, [self::PartiallyReceived, self::Received, self::Closed], true),
            self::Received => in_array(, [self::Closed], true),
            self::Closed, self::Cancelled => false,
        };
    }
}