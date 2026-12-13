<?php

declare(strict_types=1);

namespace Afree\Crm\Contracts\Exceptions;

use Afree\Crm\Contracts\Dto\OpportunityResult;
use RuntimeException;

/** L'opportunité est déjà close avec l'autre résultat : on ne bascule pas « gagnée » ↔ « perdue » par contrat. */
final class OpportunityAlreadyClosed extends RuntimeException
{
    public const CODE = 'crm.opportunity.already_closed';

    public function __construct(
        public readonly string $opportunityId,
        public readonly OpportunityResult $currentResult,
    ) {
        parent::__construct(self::CODE);
    }
}
