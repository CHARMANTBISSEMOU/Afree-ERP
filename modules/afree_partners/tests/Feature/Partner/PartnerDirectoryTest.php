<?php

declare(strict_types=1);

namespace Afree\Partners\Tests\Feature\Partner;

use Afree\Partners\Domain\Partner\Partner;
use Afree\Partners\Tests\Support\PartnersTestHelpers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Vérifie les annuaires web : rôle, organisation, état, droits et affichage des coordonnées contextuelles.
 *
 * Concepts POO : hérite de `TestCase` et réutilise les traits Laravel et le trait des préparatifs partagés.
 */
final class PartnerDirectoryTest extends TestCase
{
    use PartnersTestHelpers, RefreshDatabase;

    public function test_real_lists_are_scoped_by_role_organization_status_and_rights(): void
    {
        $org = $this->organization();
        foreach ($this->allPartnerPermissions() as $code) {
            $this->declarePermission($code);
        }
        Partner::factory()->forOrganization($org)->create(['name' => 'Client catalogue']);
        Partner::factory()->supplier()->forOrganization($org)->create(['name' => 'Fournisseur papier']);
        Partner::factory()->forOrganization($org)->create(['name' => 'Ancien client', 'status' => 'archived', 'archived_at' => now()]);
        Partner::factory()->forOrganization($this->organization())->create(['name' => 'Autre entreprise catalogue']);
        $this->actAs($this->memberWith($org, ['partners.customer.read']), $org);
        $this->get(route('partners.customers.index', ['q' => 'catalogue']))->assertOk()
            ->assertSee('Client catalogue')->assertDontSee('Autre entreprise catalogue')
            ->assertDontSee('Fournisseur papier')->assertDontSee('Données d’illustration');
        $this->get(route('partners.customers.index', ['state' => 'archived']))->assertOk()->assertSee('Ancien client')->assertDontSee('Client catalogue');
        $this->get(route('partners.customers.index', ['q' => '%']))->assertOk()->assertSee('Aucun résultat');
        $this->get(route('partners.suppliers.index'))->assertForbidden();
        $this->actAs($this->memberWith($org, ['partners.supplier.read', 'partners.supplier.create']), $org);
        $this->get(route('partners.suppliers.index'))->assertOk()->assertSee('Fournisseur papier')
            ->assertSee('Ajouter un fournisseur')->assertDontSee('Ajouter un client');
    }

    public function test_an_outdated_contacts_schema_explains_refusal_and_keeps_lists_available(): void
    {
        $org = $this->organization();
        $this->actAs($this->memberWith($org, $this->allPartnerPermissions()), $org);
        Schema::table('partners_partners', static function (Blueprint $table): void {
            $table->renameColumn('customer_billing_email', 'ancien_courriel_facturation');
        });

        try {
            $this->get(route('partners.customers.index'))->assertOk();
            $this->get(route('partners.customers.create'))->assertStatus(503)
                ->assertSee('Une mise à jour de la base de données est nécessaire.')
                ->assertDontSee('SQLSTATE');
            $this->postJson(route('partners.customers.store'), [
                'kind' => 'company', 'name' => 'Librairie de recette', 'is_customer' => true,
            ])->assertStatus(503)->assertHeader('Content-Type', 'application/problem+json');
            $this->assertDatabaseMissing('partners_partners', ['name' => 'Librairie de recette']);

            $reader = $this->memberWith($org, ['partners.customer.read']);
            $this->actAs($reader, $org)->get(route('partners.customers.create'))->assertForbidden();
        } finally {
            Schema::table('partners_partners', static function (Blueprint $table): void {
                $table->renameColumn('ancien_courriel_facturation', 'customer_billing_email');
            });
        }
    }

    public function test_creation_keeps_only_the_contextual_contact_and_shows_the_record(): void
    {
        $org = $this->organization();
        $this->actAs($this->memberWith($org, $this->allPartnerPermissions()), $org);
        $customer = ['kind' => 'company', 'name' => 'Librairie de recette', 'is_customer' => '1', 'is_supplier' => '0'];
        $this->post(route('partners.customers.store'), $customer + ['customer_billing_email' => 'Factures@example.test', 'supplier_order_email' => 'ignore@example.test'])
            ->assertRedirect();
        $supplier = ['kind' => 'company', 'name' => 'Grossiste de recette', 'is_customer' => '0', 'is_supplier' => '1'];
        $this->post(route('partners.suppliers.store'), $supplier + ['supplier_order_email' => 'Achats@example.test'])->assertRedirect();
        $c = Partner::query()->where('name', $customer['name'])->firstOrFail();
        $s = Partner::query()->where('name', $supplier['name'])->firstOrFail();
        $this->assertSame('factures@example.test', $c->customer_billing_email);
        $this->assertNull($c->supplier_order_email);
        $this->assertSame('achats@example.test', $s->supplier_order_email);
        $this->get(route('partners.customers.index'))->assertOk()->assertSee($c->name)->assertDontSee($s->name);
        $this->get(route('partners.suppliers.index'))->assertOk()->assertSee($s->name)->assertDontSee($c->name);
        $this->get(route('partners.show', $c->id))->assertOk()->assertSee('factures@example.test');
        $this->get(route('partners.show', $s->id))->assertOk()->assertSee('achats@example.test');
        $this->putJson(route('partners.update', $c->id), ['kind' => 'company', 'name' => $c->name, 'is_customer' => true, 'is_supplier' => true])->assertOk();
        $this->assertSame('factures@example.test', $c->fresh()->customer_billing_email);
        $this->get(route('partners.suppliers.index'))->assertOk()->assertSee($c->name);
        $this->assertSame(2, Partner::query()->forOrganization($org)->count());
    }
}
