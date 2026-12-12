<?php

declare(strict_types=1);

namespace Afree\Partners\Tests\Feature\Partner;

use Afree\Partners\Security\PartnersGate;
use Afree\Partners\Tests\Support\PartnersTestHelpers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Tâche A2 : droits fins et repli D3.
 *
 * Concepts POO / PHP utilisés :
 * - Héritage : la classe de test hérite de Tests\TestCase (application Laravel démarrée) puis de PHPUnit\Framework\TestCase.
 * - Traits RefreshDatabase et PartnersTestHelpers : base vide pour chaque test et méthodes d'aide partagées.
 * - setUp() : redéfinition appelée avant chaque test ; parent::setUp() doit être appelé en premier.
 * - Chaque méthode test_… est un scénario indépendant ; les assert…() comparent le résultat obtenu au résultat attendu.
 */
final class PartnersGateTest extends TestCase
{
    use PartnersTestHelpers;
    use RefreshDatabase;

    private function gate(): PartnersGate
    {
        return $this->app->make(PartnersGate::class);
    }

    public function test_real_permission_is_used_when_assigned(): void
    {
        $org = $this->organization();
        $user = $this->memberWith($org, ['partners.customer.create']);
        $this->assertTrue($this->gate()->allows($user->id, $org, 'partners.customer.create'));
        // Le code partners.supplier.create n'existe pas encore : repli sur la permission du module.
        $this->assertTrue($this->gate()->allows($user->id, $org, 'partners.supplier.create'));
    }

    public function test_declared_code_disables_the_fallback(): void
    {
        $org = $this->organization();
        $user = $this->memberWith($org, []);
        $this->declarePermission('partners.supplier.archive');
        $this->assertFalse($this->gate()->allows($user->id, $org, 'partners.supplier.archive'));
    }

    public function test_fallback_can_be_switched_off(): void
    {
        config(['partners.permissions_fallback' => false]);
        $org = $this->organization();
        $user = $this->memberWith($org, []);
        $this->assertFalse($this->gate()->allows($user->id, $org, 'partners.customer.read'));
    }

    public function test_no_module_access_means_no_fallback(): void
    {
        $org = $this->organization();
        $user = $this->memberWith($org, [], moduleAccess: false);
        $this->assertFalse($this->gate()->allows($user->id, $org, 'partners.customer.read'));
    }

    public function test_read_needs_one_role_and_write_needs_every_role(): void
    {
        $org = $this->organization();
        foreach ($this->allPartnerPermissions() as $code) {
            $this->declarePermission($code);
        }
        $user = $this->memberWith($org, ['partners.customer.read', 'partners.customer.update']);
        $gate = $this->gate();
        $this->assertTrue($gate->allowsAny($user->id, $org, 'read', ['customer', 'supplier']));
        $this->assertFalse($gate->allowsAny($user->id, $org, 'read', ['supplier']));
        $this->assertTrue($gate->allowsAll($user->id, $org, 'update', ['customer']));
        $this->assertFalse($gate->allowsAll($user->id, $org, 'update', ['customer', 'supplier']));
        $this->assertFalse($gate->allowsAll($user->id, $org, 'update', []));
    }

    public function test_permission_is_scoped_to_the_organization(): void
    {
        $org = $this->organization();
        $other = $this->organization();
        $user = $this->memberWith($org, ['partners.customer.read']);
        $this->assertFalse($this->gate()->allows($user->id, $other, 'partners.customer.read'));
    }
}
