<?php

declare(strict_types=1);

namespace Afree\Sales\Contracts\Dto;

/** Cycle logistique (cahier §5). Les transitions sont codées par le Membre 2. */
enum OrderStatus: string
{
    case Draft = 'draft';
    case Validated = 'validated';
    case PartiallyDelivered = 'partially_delivered';
    case Delivered = 'delivered';
    case Cancelled = 'cancelled';
}
