<?php

declare(strict_types=1);

namespace Afree\Crm\Contracts\Events;

/** « crm.lead.created » : un prospect vient d'être enregistré. */
final class LeadCreated extends CrmEvent
{
    public const NAME = 'crm.lead.created';

    public function __construct(
        string $organizationId,
        public readonly string $leadId,
        public readonly string $status,
        public readonly ?int $ownerUserId,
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
        return ['leadId' => $this->leadId, 'status' => $this->status, 'ownerUserId' => $this->ownerUserId];
    }
}
