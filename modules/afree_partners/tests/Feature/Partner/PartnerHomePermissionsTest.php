<?php

declare(strict_types=1);

namespace Afree\Partners\Tests\Feature\Partner;

use Afree\Partners\Tests\Support\PartnersTestHelpers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class PartnerHomePermissionsTest extends TestCase
{
    use PartnersTestHelpers, RefreshDatabase;

    private const ACTIONS = [
        'partners.customer.read' => ['partners.customers.index', 'btn'],
        'partners.customer.create' => ['partners.customers.create', 'btn pt-home-create'],
        'partners.supplier.read' => ['partners.suppliers.index', 'btn'],
        'partners.supplier.create' => ['partners.suppliers.create', 'btn pt-home-create'],
    ];

    public function test_home_only_offers_actions_allowed_by_each_real_route(): void
    {
        $org = $this->organization();
        foreach (array_keys(self::ACTIONS) as $code) {
            $this->declarePermission($code);
        }

        $scenarios = [
            ['partners.customer.read'],
            ['partners.supplier.create'],
            [],
            array_keys(self::ACTIONS),
        ];

        foreach ($scenarios as $permissions) {
            $this->actAs($this->memberWith($org, $permissions), $org);
            $home = $this->get(route('afree.module.page', 'afree_partners'))->assertOk();

            foreach (self::ACTIONS as $code => [$route, $class]) {
                $url = route($route);
                $button = sprintf('class="%s" href="%s"', $class, $url);
                if (in_array($code, $permissions, true)) {
                    $home->assertSee($button, false);
                    $this->get($url)->assertOk();
                } else {
                    $home->assertDontSee($button, false);
                    $this->get($url)->assertForbidden();
                }
            }
        }
    }

    public function test_home_keeps_the_same_legacy_fallback_as_the_real_routes(): void
    {
        $org = $this->organization();
        config(['partners.permissions_fallback' => true]);
        $this->actAs($this->memberWith($org, []), $org);
        $home = $this->get(route('afree.module.page', 'afree_partners'))->assertOk();

        foreach (self::ACTIONS as [$route, $class]) {
            $url = route($route);
            $home->assertSee(sprintf('class="%s" href="%s"', $class, $url), false);
            $this->get($url)->assertOk();
        }
    }
}
