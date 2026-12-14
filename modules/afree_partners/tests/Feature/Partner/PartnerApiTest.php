<?php

declare(strict_types=1);

namespace Afree\Partners\Tests\Feature\Partner;

use Afree\Partners\Domain\Partner\Partner;
use Afree\Partners\Tests\Support\PartnersTestHelpers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Vérifie les réponses JSON, le filtrage par organisation, les permissions et la validation des listes.
 *
 * Concepts POO : hérite de `TestCase` et réutilise les traits de préparation et de base de données pour isoler les scénarios.
 */
final class PartnerApiTest extends TestCase
{
    use PartnersTestHelpers;
    use RefreshDatabase;

    public function test_customer_and_supplier_endpoints_share_scoped_listing_filters_and_pagination(): void
    {
        $organization = $this->organization();
        foreach ($this->allPartnerPermissions() as $permission) {
            $this->declarePermission($permission);
        }
        $customer = Partner::factory()->forOrganization($organization)->create(['name' => 'École Acacias', 'phone' => '+237 699 000 000', 'tax_id' => null]);
        Partner::factory()->supplier()->forOrganization($organization)->create(['name' => 'Grossiste Papier', 'tax_id' => null]);
        Partner::factory()->create(['name' => 'Client d’une autre organisation', 'tax_id' => null]);
        $this->actAs($this->memberWith($organization, ['partners.customer.read', 'partners.supplier.read']), $organization);

        $this->getJson('/api/v1/partners/clients?q=699&per_page=1')->assertOk()
            ->assertJsonPath('data.0.id', $customer->id)->assertJsonPath('meta.total', 1)
            ->assertJsonPath('meta.per_page', 1);
        $this->getJson('/api/v1/partners/fournisseurs?status=all')->assertOk()
            ->assertJsonPath('data.0.name', 'Grossiste Papier')->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/partners/clients?sort=notes')->assertUnprocessable()
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonPath('type', 'about:blank')->assertJsonPath('status', 422);
        $this->getJson('/api/v1/partners/clients?per_page=101')->assertUnprocessable();
    }

    public function test_api_enforces_session_permissions_and_returns_problem_details(): void
    {
        $this->declarePermission('partners.supplier.read');

        $this->get('/api/v1/partners/clients')->assertUnauthorized()
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonPath('status', 401);

        $organization = $this->organization();
        $this->actAs($this->memberWith($organization, ['partners.customer.read']), $organization);
        $this->getJson('/api/v1/partners/fournisseurs')->assertForbidden()
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonPath('status', 403);
    }
}
