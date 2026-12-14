<?php

declare(strict_types=1);

namespace Afree\Crm\Tests\Contract;

use Afree\Crm\Contracts\Dto\OpportunityResult;
use Afree\Crm\Contracts\Events\OpportunityLost;
use Afree\Crm\Contracts\Events\OpportunityWon;
use Afree\Crm\Contracts\Exceptions\OpportunityAlreadyClosed;
use Afree\Crm\Contracts\Exceptions\OpportunityNotFound;
use Afree\Crm\Contracts\Services\OpportunityOutcomeRecorder;
use Afree\Crm\Contracts\Services\OpportunityQuery;
use Afree\Crm\Tests\Support\ConversionFixtures;
use Afree\Crm\Tests\Support\CrmTestHelpers;
use Afree\Crm\Tests\Support\OpportunityFixtures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Tests\TestCase;

/** Contrats publiés aux autres modules : OpportunityQuery et OpportunityOutcomeRecorder (docs/contracts.md). */
final class OpportunityContractsTest extends TestCase
{
    use ConversionFixtures;
    use CrmTestHelpers;
    use OpportunityFixtures;
    use RefreshDatabase;

    private string $organizationId;

    private string $leadId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->organizationId = $this->organization();
        $this->leadId = $this->insertLead($this->organizationId, ['converted_partner_id' => (string) Str::uuid(), 'status' => 'converted']);
        Event::fake([OpportunityWon::class, OpportunityLost::class]);
    }

    private function query(): OpportunityQuery
    {
        return $this->app->make(OpportunityQuery::class);
    }

    private function recorder(): OpportunityOutcomeRecorder
    {
        return $this->app->make(OpportunityOutcomeRecorder::class);
    }

    public function test_query_returns_a_summary_without_contact_data(): void
    {
        $id = $this->insertOpportunity($this->organizationId, $this->leadId, ['owner_user_id' => 12]);

        $summary = $this->query()->requireById($this->organizationId, $id);

        $this->assertSame($id, $summary->id);
        $this->assertSame($this->leadId, $summary->leadId);
        $this->assertSame($this->lead($this->leadId)->converted_partner_id, $summary->customerId);
        $this->assertSame('proposal', $summary->stage);
        $this->assertSame(12, $summary->ownerUserId);
        $this->assertTrue($summary->isOpen());
        $this->assertSame(
            ['id', 'leadId', 'customerId', 'title', 'stage', 'result', 'ownerUserId', 'nextActionOn', 'closedAt'],
            array_keys(get_object_vars($summary)),
        );
    }

    public function test_query_lists_by_lead_and_by_customer_and_never_crosses_organizations(): void
    {
        $first = $this->insertOpportunity($this->organizationId, $this->leadId, ['created_at' => now()->subDay()]);
        $second = $this->insertOpportunity($this->organizationId, $this->leadId);
        $other = $this->organization();
        $foreignLead = $this->insertLead($other);
        $foreign = $this->insertOpportunity($other, $foreignLead);
        $customerId = (string) $this->lead($this->leadId)->converted_partner_id;

        $this->assertSame([$second, $first], array_map(fn ($o) => $o->id, $this->query()->forLead($this->organizationId, $this->leadId)));
        $this->assertSame([$second, $first], array_map(fn ($o) => $o->id, $this->query()->forCustomer($this->organizationId, $customerId)));
        $this->assertSame([], $this->query()->forLead($this->organizationId, $foreignLead));
        $this->assertNull($this->query()->findById($this->organizationId, $foreign));

        $this->expectException(OpportunityNotFound::class);
        $this->query()->requireById($this->organizationId, $foreign);
    }

    public function test_recording_a_win_is_idempotent_and_emits_one_event(): void
    {
        $id = $this->insertOpportunity($this->organizationId, $this->leadId);

        $won = $this->recorder()->recordWon($this->organizationId, $id, 7, 'corr-1');
        $replay = $this->recorder()->recordWon($this->organizationId, $id, 7, 'corr-2');

        $this->assertSame(OpportunityResult::Won, $won->result);
        $this->assertNotNull($won->closedAt);
        $this->assertSame($won->closedAt, $replay->closedAt);
        Event::assertDispatchedTimes(OpportunityWon::class, 1);
        Event::assertDispatched(OpportunityWon::class, fn (OpportunityWon $e): bool => $e->opportunityId === $id
            && $e->leadId === $this->leadId
            && $e->customerId === $won->customerId
            && $e->correlationId === 'corr-1'
            && $e->actorUserId === 7);
    }

    public function test_a_lost_opportunity_keeps_its_reason_in_history_and_cannot_become_won(): void
    {
        $id = $this->insertOpportunity($this->organizationId, $this->leadId);

        $lost = $this->recorder()->recordLost($this->organizationId, $id, 7, '  Budget reporté à l’an prochain  ');

        $this->assertSame(OpportunityResult::Lost, $lost->result);
        $note = DB::table('crm_activities')->where('opportunity_id', $id)->sole();
        $this->assertSame('note', $note->type);
        $this->assertSame('Budget reporté à l’an prochain', $note->content);
        Event::assertDispatchedTimes(OpportunityLost::class, 1);

        try {
            $this->recorder()->recordWon($this->organizationId, $id, 7);
            $this->fail('Une opportunité perdue ne doit pas devenir gagnée par contrat.');
        } catch (OpportunityAlreadyClosed $e) {
            $this->assertSame(OpportunityResult::Lost, $e->currentResult);
            $this->assertSame('crm.opportunity.already_closed', $e->getMessage());
        }
        Event::assertNotDispatched(OpportunityWon::class);
    }

    public function test_recorder_refuses_other_organizations_and_too_long_reasons(): void
    {
        $other = $this->organization();
        $foreign = $this->insertOpportunity($other, $this->insertLead($other));

        try {
            $this->recorder()->recordWon($this->organizationId, $foreign, 7);
            $this->fail('Une opportunité d’une autre organisation doit être introuvable.');
        } catch (OpportunityNotFound $e) {
            $this->assertSame($foreign, $e->opportunityId);
        }
        $this->assertNull(DB::table('crm_opportunities')->where('id', $foreign)->value('result'));

        $id = $this->insertOpportunity($this->organizationId, $this->leadId);
        $this->expectException(InvalidArgumentException::class);
        $this->recorder()->recordLost($this->organizationId, $id, 7, str_repeat('x', 191));
    }
}
