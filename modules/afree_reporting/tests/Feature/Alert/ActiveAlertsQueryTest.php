<?php

declare(strict_types=1);

namespace Afree\Reporting\Tests\Feature\Alert;

use Afree\Reporting\Domain\Alert\AlertCandidate;
use Afree\Reporting\Infrastructure\Alert\DatabaseAlertRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Vérifie en base la liste des alertes actives. */
final class ActiveAlertsQueryTest extends TestCase
{
    use RefreshDatabase;

    private const ORG_A = '11111111-1111-1111-1111-111111111111';

    private const ORG_B = '22222222-2222-2222-2222-222222222222';

    /** @return list<string> */
    private function sources(array $alerts): array
    {
        $sources = array_map(fn ($alert) => $alert->sourceId, $alerts);
        sort($sources);

        return $sources;
    }

    public function test_only_active_alerts_of_the_organization_are_listed(): void
    {
        $repo = new DatabaseAlertRepository();
        $repo->createIfAbsent(new AlertCandidate('low_stock', self::ORG_A, 'prd-1', 'Stock bas : cahiers'));
        $repo->createIfAbsent(new AlertCandidate('low_stock', self::ORG_A, 'prd-2', 'Stock bas : stylos'));
        $repo->createIfAbsent(new AlertCandidate('low_stock', self::ORG_B, 'prd-9', 'Stock bas : autre société'));
        $repo->close(self::ORG_A, 'low_stock', 'prd-1');

        $this->assertSame(['prd-2'], $this->sources($repo->listActive(self::ORG_A)));
        $this->assertSame(['prd-9'], $this->sources($repo->listActive(self::ORG_B)));
    }

    public function test_alerts_can_be_filtered_by_rule(): void
    {
        $repo = new DatabaseAlertRepository();
        $repo->createIfAbsent(new AlertCandidate('low_stock', self::ORG_A, 'prd-1', 'Stock bas'));
        $repo->createIfAbsent(new AlertCandidate('overdue_invoice', self::ORG_A, 'inv-1', 'Facture en retard'));

        $this->assertSame(['prd-1'], $this->sources($repo->listActive(self::ORG_A, 'low_stock')));
        $this->assertSame(['inv-1'], $this->sources($repo->listActive(self::ORG_A, 'overdue_invoice')));
        $this->assertCount(2, $repo->listActive(self::ORG_A));
    }

    public function test_an_alert_raised_again_after_closing_is_listed_once(): void
    {
        $repo = new DatabaseAlertRepository();
        $candidate = new AlertCandidate('low_stock', self::ORG_A, 'prd-1', 'Stock bas : cahiers');

        $repo->createIfAbsent($candidate);
        $repo->close(self::ORG_A, 'low_stock', 'prd-1');
        $repo->createIfAbsent($candidate);

        $this->assertCount(1, $repo->listActive(self::ORG_A));
    }

    public function test_organization_without_alert_gets_an_empty_list(): void
    {
        $this->assertSame([], (new DatabaseAlertRepository())->listActive(self::ORG_A));
    }
}