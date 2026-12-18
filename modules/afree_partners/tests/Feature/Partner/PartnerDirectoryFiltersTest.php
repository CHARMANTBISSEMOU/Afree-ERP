<?php

declare(strict_types=1);

namespace Afree\Partners\Tests\Feature\Partner;

use Afree\Partners\Domain\Partner\Partner;
use Afree\Partners\Tests\Support\PartnersTestHelpers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Vérifie les filtres de recherche, le tri et la limite de pagination de l'annuaire web.
 *
 * Concepts POO : réutilise les traits `PartnersTestHelpers` et `RefreshDatabase` pour préparer des scénarios cohérents.
 */
final class PartnerDirectoryFiltersTest extends TestCase
{
    use PartnersTestHelpers;
    use RefreshDatabase;

    public function test_directory_supports_phone_search_sorting_and_bounded_page_sizes(): void
    {
        $organization = $this->organization();
        foreach ($this->allPartnerPermissions() as $permission) {
            $this->declarePermission($permission);
        }
        Partner::factory()->forOrganization($organization)->create(['name' => 'Zulu École', 'reference' => 'CLI-2026-0001', 'email' => 'zulu@example.test', 'phone' => '+237 600 111 222', 'tax_id' => null]);
        Partner::factory()->forOrganization($organization)->create(['name' => 'Alpha École', 'reference' => 'CLI-2026-0002', 'email' => 'alpha@example.test', 'phone' => null, 'tax_id' => null]);
        $this->actAs($this->memberWith($organization, ['partners.customer.read']), $organization);

        $this->get('/espace/afree_partners/clients?q=600')->assertOk()
            ->assertSee('Zulu École')->assertDontSee('Alpha École');
        $this->get('/espace/afree_partners/clients?sort=name&direction=asc&per_page=1')->assertOk()
            ->assertSee('Alpha École')->assertDontSee('Zulu École')
            ->assertSee('name="sort"', false)->assertSee('name="per_page"', false)
            ->assertSee('aria-live="polite"', false);
        $this->getJson('/espace/afree_partners/clients?sort=notes')->assertUnprocessable();
        $this->getJson('/espace/afree_partners/clients?per_page=101')->assertUnprocessable();
    }
}
