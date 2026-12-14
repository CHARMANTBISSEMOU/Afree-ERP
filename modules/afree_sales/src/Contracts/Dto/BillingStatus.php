<?php

declare(strict_types=1);

namespace Afree\Sales\Contracts\Dto;

/** Distinct du cycle logistique. À convenir avec le groupe 8. */
enum BillingStatus: string
{
    case NotInvoiced = 'not_invoiced';
    case Invoiced = 'invoiced';
    case Paid = 'paid';
}
