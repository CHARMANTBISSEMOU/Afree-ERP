<?php

declare(strict_types=1);

namespace Afree\Sales\Contracts\Dto;

/** À confirmer avec le Membre 1. */
enum QuoteStatus: string
{
    case Draft = 'draft';
    case Sent = 'sent';
    case Accepted = 'accepted';
    case Refused = 'refused';
    case Expired = 'expired';
}
