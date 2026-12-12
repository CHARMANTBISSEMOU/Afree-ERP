<?php

declare(strict_types=1);

namespace Afree\Partners\Tests\Feature\Partner;

use Afree\Base\Security\RequireActiveOrganization;
use Afree\Partners\Domain\Partner\Partner;
use Afree\Partners\PartnersServiceProvider;
use Afree\Partners\Security\EnsurePartnersActive;
use Afree\Partners\Tests\Support\PartnersTestHelpers;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Tâche A2 : squelette technique du module.
 *
 * Concepts POO / PHP utilisés :
 * - Héritage : la classe de test hérite de Tests\TestCase (application Laravel démarrée) puis de PHPUnit\Framework\TestCase.
 * - Traits RefreshDatabase et PartnersTestHelpers : base vide pour chaque test et méthodes d'aide partagées.
 * - setUp() : redéfinition appelée avant chaque test ; parent::setUp() doit être appelé en premier.
 * - Chaque méthode test_… est un scénario indépendant ; les assert…() comparent le résultat obtenu au résultat attendu.
 */
final class SkeletonTest extends TestCase
{
    use PartnersTestHelpers;
    use RefreshDatabase;

    public function test_provider_is_loaded_with_config_views_and_translations(): void
    {
        $this->assertArrayHasKey(PartnersServiceProvider::class, $this->app->getLoadedProviders());
        $this->assertTrue(config('partners.permissions_fallback'));
        $this->assertSame('CLI', config('partners.reference_prefixes.customer'));
        $this->assertArrayHasKey('partners', view()->getFinder()->getHints());
        $this->app->setLocale('fr');
        $this->assertSame('Ajouter un client', __('partners::partners.create.customer'));
        $this->app->setLocale('en');
        $this->assertSame('Add a customer', __('partners::partners.create.customer'));
    }

    public function test_migrations_create_the_module_tables(): void
    {
        $this->assertTrue(Schema::hasColumns('partners_partners', [
            'id', 'organization_id', 'reference', 'kind', 'name', 'trade_name', 'is_customer', 'is_supplier', 'tax_id',
            'email', 'phone', 'website', 'category_id', 'payment_term_id', 'sales_rep_user_id', 'notes', 'status',
            'archived_at', 'created_by', 'updated_by', 'created_at', 'updated_at',
        ]));
        $this->assertTrue(Schema::hasColumns('partners_sequences', ['organization_id', 'prefix', 'year', 'last_number']));
        $indexes = array_column(Schema::getIndexes('partners_partners'), 'name');
        foreach (['partners_partners_org_reference_unique', 'partners_partners_org_tax_id_unique', 'partners_partners_org_status_index', 'partners_partners_org_name_index'] as $index) {
            $this->assertContains($index, $indexes);
        }
    }

    public function test_model_uses_ordered_uuid_and_factory(): void
    {
        $partner = Partner::factory()->create();
        $this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $partner->id);
        $this->assertSame(['customer'], $partner->roles());
        $this->assertSame(['supplier'], Partner::factory()->supplier()->create()->roles());
        $this->assertTrue(Partner::factory()->archived()->create()->isArchived());
    }

    public function test_tax_id_is_unique_per_organization_only(): void
    {
        $org = $this->organization();
        Partner::factory()->forOrganization($org)->create(['tax_id' => 'M0123']);
        Partner::factory()->forOrganization($org)->count(2)->create(['tax_id' => null]);
        Partner::factory()->create(['tax_id' => 'M0123']);
        $this->assertSame(4, Partner::query()->count());

        $this->expectException(UniqueConstraintViolationException::class);
        Partner::factory()->forOrganization($org)->create(['tax_id' => 'M0123']);
    }

    public function test_module_must_be_active_in_the_current_organization(): void
    {
        Route::middleware(['web', 'auth', RequireActiveOrganization::class, EnsurePartnersActive::class])
            ->get('/_test/partners-ping', fn () => 'pong');
        $org = $this->organization(false);
        $user = $this->memberWith($org, []);

        $this->actAs($user, $org)->get('/_test/partners-ping')->assertNotFound();
        $this->setPartnersState($org, 'installed');
        $this->get('/_test/partners-ping')->assertNotFound();
        $this->setPartnersState($org, 'active');
        $this->get('/_test/partners-ping')->assertOk()->assertSee('pong');

        $outsider = $this->memberWith($this->organization(), []);
        $this->actAs($outsider, $org)->get('/_test/partners-ping')->assertForbidden();
        $this->actAs($this->memberWith($org, [], moduleAccess: false), $org)->get('/_test/partners-ping')->assertForbidden();
    }

    public function test_permissions_command_creates_codes_for_a_role(): void
    {
        DB::table('base_roles')->insert(['code' => 'admin']);
        $this->artisan('partners:permissions')->assertSuccessful();
        $this->assertSame(10, DB::table('base_permissions')->where('code', 'like', 'partners.%')->count());
        $this->artisan('partners:permissions', ['--role' => 'inconnu'])->assertFailed();
    }
}
