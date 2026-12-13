<?php

declare(strict_types=1);

namespace Afree\Crm\Contracts\Exceptions;

use RuntimeException;

/** Opportunité absente de l'organisation demandée (une opportunité d'une autre organisation est « introuvable »). */
final class OpportunityNotFound extends RuntimeException
{
    public const CODE = 'crm.opportunity.not_found';

    public function __construct(public readonly string $opportunityId)
    {
        parent::__construct(self::CODE);
    }
}
