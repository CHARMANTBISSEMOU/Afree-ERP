<?php

declare(strict_types=1);

namespace Afree\Reporting\Tests\Feature\Alert;

use Afree\Reporting\Domain\Alert\AlertCandidate;
use Afree\Reporting\Infrastructure\Alert\DatabaseAlertRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Vérifie en base que la même alerte reçue deux fois n'est enregistrée qu'une fois. */
final class DatabaseAlertRepositoryTest extends TestCase
{
    use RefreshDatabase;

    private function candidate(string $org, string $source): AlertCandidate
    {
        return new AlertCandidate('low_stock', $org, $source, 'Stock bas : Ramettes A4 (3.000 restants, seuil 10.000)');
    }

    public function test_same_alert_is_stored_only_once(): void
    {
        $repo = new DatabaseAlertRepository();
        $org = '11111111-1111-1111-1111-111111111111';

        $this->assertTrue($repo->createIfAbsent($this->candidate($org, 'prd-1')));
        $this->assertFalse($repo->createIfAbsent($this->candidate($org, 'prd-1')));

        $this->assertSame(1, DB::table('reporting_alerts')->count());
        $this->assertSame('open', DB::table('reporting_alerts')->value('status'));
    }

    public function test_another_product_creates_another_alert(): void
    {
        $repo = new DatabaseAlertRepository();
        $org = '11111111-1111-1111-1111-111111111111';

        $this->assertTrue($repo->createIfAbsent($this->candidate($org, 'prd-1')));
        $this->assertTrue($repo->createIfAbsent($this->candidate($org, 'prd-2')));

        $this->assertSame(2, DB::table('reporting_alerts')->count());
    }

    public function test_two_organizations_keep_their_own_alert(): void
    {
        $repo = new DatabaseAlertRepository();

        $this->assertTrue($repo->createIfAbsent($this->candidate('11111111-1111-1111-1111-111111111111', 'prd-1')));
        $this->assertTrue($repo->createIfAbsent($this->candidate('22222222-2222-2222-2222-222222222222', 'prd-1')));

        $this->assertSame(2, DB::table('reporting_alerts')->count());
    }
    public function test_new_alert_is_created_after_the_previous_one_is_closed(): void
    {
        $repo = new DatabaseAlertRepository();
        $org = '11111111-1111-1111-1111-111111111111';

        $this->assertTrue($repo->createIfAbsent($this->candidate($org, 'prd-1')));
        $this->assertFalse($repo->createIfAbsent($this->candidate($org, 'prd-1'))); // même rupture
        $this->assertTrue($repo->close($org, 'low_stock', 'prd-1'));

        $this->assertTrue($repo->createIfAbsent($this->candidate($org, 'prd-1'))); // nouvelle rupture
        $this->assertFalse($repo->createIfAbsent($this->candidate($org, 'prd-1'))); // pas de doublon

        $this->assertSame(2, DB::table('reporting_alerts')->count());
        $this->assertSame(1, DB::table('reporting_alerts')->where('status', 'open')->count());
        $this->assertSame(1, DB::table('reporting_alerts')->where('status', 'closed')->count());
    }

    public function test_closing_an_unknown_or_already_closed_alert_changes_nothing(): void
    {
        $repo = new DatabaseAlertRepository();
        $org = '11111111-1111-1111-1111-111111111111';

        $this->assertFalse($repo->close($org, 'low_stock', 'prd-1')); // aucune alerte

        $repo->createIfAbsent($this->candidate($org, 'prd-1'));
        $this->assertTrue($repo->close($org, 'low_stock', 'prd-1'));
        $this->assertFalse($repo->close($org, 'low_stock', 'prd-1')); // déjà clôturée
    }

    public function test_closing_only_affects_its_own_organization(): void
    {
        $repo = new DatabaseAlertRepository();
        $orgA = '11111111-1111-1111-1111-111111111111';
        $orgB = '22222222-2222-2222-2222-222222222222';

        $repo->createIfAbsent($this->candidate($orgA, 'prd-1'));
        $repo->createIfAbsent($this->candidate($orgB, 'prd-1'));

        $this->assertTrue($repo->close($orgA, 'low_stock', 'prd-1'));
        $this->assertSame(1, DB::table('reporting_alerts')->where('status', 'open')->count());
        $this->assertSame($orgB, DB::table('reporting_alerts')->where('status', 'open')->value('organization_id'));
    }
}
