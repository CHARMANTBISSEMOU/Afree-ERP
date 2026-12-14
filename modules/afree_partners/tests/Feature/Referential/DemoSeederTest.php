<?php

declare(strict_types=1);

namespace Afree\Partners\Tests\Feature\Referential;

use Afree\Partners\Database\Seeders\DemoSeeder;
use Afree\Partners\Domain\Partner\Partner;
use Afree\Partners\Tests\Support\PartnersTestHelpers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Vérifie le seeder de démonstration fictif et son idempotence (tâche B6, issue #92).
 */
final class DemoSeederTest extends TestCase
{
    use PartnersTestHelpers;
    use RefreshDatabase;

    public function test_demo_seeder_creates_stationery_partners_and_is_idempotent(): void
    {
        require_once dirname(__DIR__, 3).'/database/seeders/DemoSeeder.php';

        $org = $this->organization();
        $seeder = new DemoSeeder;
        $seeder->run($org);

        $partners = Partner::query()->forOrganization($org)->get();
        $this->assertCount(4, $partners);
        $this->assertSame(2, $partners->where('is_customer', true)->count());
        $this->assertSame(3, $partners->where('is_supplier', true)->count());
        $this->assertSame(1, $partners->where('is_customer', true)->where('is_supplier', true)->count());

        // Idempotence : une seconde exécution ne crée aucun doublon.
        $seeder->run($org);
        $this->assertSame(4, Partner::query()->forOrganization($org)->count());
    }
}
