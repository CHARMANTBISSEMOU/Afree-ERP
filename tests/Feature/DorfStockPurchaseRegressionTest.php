<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class DorfStockPurchaseRegressionTest extends TestCase
{
    use RefreshDatabase;

    public function test_legacy_shortcuts_open_business_screens_only_in_the_authorized_organization(): void
    {
        self::assertSame('sqlite', DB::connection()->getDriverName());
        self::assertSame(':memory:', DB::connection()->getDatabaseName());

        $this->post('/premier-demarrage', [
            'workspace' => 'dorf-regression',
            'name' => 'Administrateur fictif',
            'email' => 'dorf-regression@example.invalid',
            'password' => 'fictif-regression-dorf',
            'password_confirmation' => 'fictif-regression-dorf',
        ])->assertRedirect('/accueil');
        foreach (['afree_catalog', 'afree_partners', 'afree_stock', 'afree_purchases'] as $module) {
            $this->post("/modules/{$module}/installer")->assertRedirect("/modules/{$module}/prete");
        }

        $shortcuts = [
            '/espace/afree_stock/disponibilites' => '/espace/afree_inventory/niveaux',
            '/espace/afree_stock/nouvelle-entree' => '/espace/afree_inventory/entrees/nouvelle',
            '/espace/afree_purchases/commandes-fournisseurs' => '/espace/afree_purchase/commandes',
            '/espace/afree_purchases/nouvelle-commande' => '/espace/afree_purchase/commandes/creer',
        ];
        foreach ($shortcuts as $shortcut => $destination) {
            $this->get($shortcut)->assertRedirect($destination);
            $this->get($destination)->assertOk();
        }

        $admin = auth()->user();
        $dorf = DB::table('base_organizations')->where('key', 'dorf-regression')->value('id');
        $member = User::factory()->create();
        DB::table('base_memberships')->insert(['user_id' => $member->id, 'organization_id' => $dorf]);
        $this->actingAs($member)->withSession(['organization_id' => $dorf]);
        foreach ($shortcuts as $shortcut => $destination) {
            $this->get($shortcut)->assertForbidden();
            $this->get($destination)->assertForbidden();
        }

        $other = (string) Str::uuid();
        DB::table('base_organizations')->insert(['id' => $other, 'key' => 'dorf-temoin']);
        $membership = DB::table('base_memberships')->insertGetId(['user_id' => $admin->id, 'organization_id' => $other]);
        DB::table('base_membership_roles')->insert([
            'membership_id' => $membership,
            'role_id' => DB::table('base_roles')->where('code', 'admin')->value('id'),
        ]);
        $this->actingAs($admin)->withSession(['organization_id' => $other]);
        foreach ($shortcuts as $shortcut => $destination) {
            $this->get($shortcut)->assertNotFound();
            $this->get($destination)->assertNotFound();
        }
    }
}
