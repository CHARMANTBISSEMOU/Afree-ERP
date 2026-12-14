<?php

declare(strict_types=1);

namespace Afree\Crm\Tests\Contract;

use Afree\Crm\Contracts\Events\LeadConverted;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Tests\TestCase;

final class LeadConvertedContractTest extends TestCase
{
    public function test_event_is_published_after_commit_with_a_versioned_payload_and_no_contact_data(): void
    {
        $event = new LeadConverted('org-1', 'lead-1', 'customer-1', false, 7, 'corr-1');

        $this->assertInstanceOf(ShouldDispatchAfterCommit::class, $event);
        $this->assertSame([
            'eventId', 'event', 'version', 'occurredAt', 'organizationId', 'correlationId',
            'leadId', 'customerId', 'reused', 'actorUserId',
        ], array_keys($event->toArray()));
        $this->assertSame('crm.lead.converted', $event->toArray()['event']);
        $this->assertSame(1, $event->toArray()['version']);
    }
}
