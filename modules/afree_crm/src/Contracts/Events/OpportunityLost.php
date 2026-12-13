<?php

declare(strict_types=1);

namespace Afree\Crm\Contracts\Events;

/** « crm.opportunity.lost » : une opportunité vient d'être close comme perdue. */
final class OpportunityLost extends CrmEvent
{
    public const NAME = 'crm.opportunity.lost';

    public function __construct(
        string $organizationId,
        public readonly string $opportunityId,
        public readonly string $leadId,
        public readonly ?string $customerId,
        int $actorUserId,
        string $correlationId,
    ) {
        parent::__construct($organizationId, $actorUserId, $correlationId);
    }

    public function name(): string
    {
        return self::NAME;
    }

    protected function payload(): array
    {
        return ['opportunityId' => $this->opportunityId, 'leadId' => $this->leadId, 'customerId' => $this->customerId];
    }
}
