<?php

declare(strict_types=1);

namespace Afree\Hr\Tests\Integration;

use Afree\Base\Tenancy\OrganizationContext;
use Afree\Hr\Security\HrGate;
use Afree\Hr\Tests\Support\HrTestHelpers;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Concepts PHPUnit utilisés :
 * - Test d'intégration : le garde travaille avec les vraies tables du socle dans une base SQLite.
 * - RefreshDatabase : recrée les tables avant chaque test, donc chaque test part d'une base vide.
 */
final class HrGateTest extends TestCase
{
    use HrTestHelpers;
    use RefreshDatabase;

    private const CODE = 'hr.department.create';

    private function gate(): HrGate
    {
        return new HrGate(new OrganizationContext());
    }

    public function test_the_assigned_permission_is_enough(): void
    {
        $org = $this->organization();
        $user = $this->memberWith($org, [self::CODE], false);

        $this->assertTrue($this->gate()->allows($user->id, $org, self::CODE));
    }

    public function test_module_access_is_enough_while_the_code_is_not_declared(): void
    {
        config(['hr.permissions_fallback' => true]);
        $org = $this->organization();
        $user = $this->memberWith($org, []);

        $this->assertTrue($this->gate()->allows($user->id, $org, self::CODE));
    }

    public function test_a_declared_code_disables_the_fallback(): void
    {
        $org = $this->organization();
        $user = $this->memberWith($org, []);
        $this->declarePermission(self::CODE);

        $this->assertFalse($this->gate()->allows($user->id, $org, self::CODE));
    }

    public function test_the_fallback_can_be_switched_off(): void
    {
        config(['hr.permissions_fallback' => false]);
        $org = $this->organization();
        $user = $this->memberWith($org, []);

        $this->assertFalse($this->gate()->allows($user->id, $org, self::CODE));
    }

    public function test_no_module_access_means_no_fallback(): void
    {
        $org = $this->organization();
        $user = $this->memberWith($org, [], false);

        $this->assertFalse($this->gate()->allows($user->id, $org, self::CODE));
    }

    public function test_the_permission_is_scoped_to_the_organization(): void
    {
        $org = $this->organization();
        $other = $this->organization();
        $user = $this->memberWith($org, [self::CODE]);

        $this->assertTrue($this->gate()->allows($user->id, $org, self::CODE));
        $this->assertFalse($this->gate()->allows($user->id, $other, self::CODE));
    }

    public function test_a_user_who_is_not_a_member_is_refused(): void
    {
        $org = $this->organization();
        $user = User::factory()->create();

        $this->assertFalse($this->gate()->allows($user->id, $org, self::CODE));
    }

    public function test_declared_codes_follow_the_module_resource_action_format(): void
    {
        $manifest = json_decode(
            (string) file_get_contents(dirname(__DIR__, 2).'/module.json'),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );
        $manifestCodes = $manifest['permissions'];
        $gateCodes = HrGate::CODES;
        sort($manifestCodes);
        sort($gateCodes);
        $this->assertSame($manifestCodes, $gateCodes);

        foreach (HrGate::CODES as $code) {
            $this->assertMatchesRegularExpression('/^hr\.[a-z_]+\.[a-z_]+$/', $code);
        }
    }
}
