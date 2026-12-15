<?php

declare(strict_types=1);

namespace Afree\Hr\Tests\Integration;

use Afree\Base\Tenancy\OrganizationContext;
use Afree\Hr\Infrastructure\Adapters\OrganizationContextUserDirectory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Concepts PHPUnit utilisés :
 * - Test d'intégration : l'adaptateur travaille avec les vraies tables du socle (base_organizations,
 *   base_memberships) dans une base SQLite.
 * - RefreshDatabase : recrée les tables avant chaque test, donc chaque test part d'une base vide.
 */
final class OrganizationContextUserDirectoryTest extends TestCase
{
    use RefreshDatabase;

    private OrganizationContextUserDirectory $directory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->directory = new OrganizationContextUserDirectory(new OrganizationContext());
    }

    public function test_an_active_member_is_recognized(): void
    {
        $org = $this->organization();
        $user = $this->member($org);

        $this->assertTrue($this->directory->isActiveMember($org, $user->id));
    }

    public function test_a_user_who_is_not_a_member_is_refused(): void
    {
        $org = $this->organization();
        $user = User::factory()->create();

        $this->assertFalse($this->directory->isActiveMember($org, $user->id));
    }

    public function test_a_member_of_another_organization_is_refused(): void
    {
        $org = $this->organization();
        $other = $this->organization();
        $user = $this->member($other);

        $this->assertFalse($this->directory->isActiveMember($org, $user->id));
        $this->assertTrue($this->directory->isActiveMember($other, $user->id));
    }

    public function test_an_inactive_membership_is_refused(): void
    {
        $org = $this->organization();
        $user = $this->member($org);
        DB::table('base_memberships')
            ->where('user_id', $user->id)
            ->where('organization_id', $org)
            ->update(['active' => false]);

        $this->assertFalse($this->directory->isActiveMember($org, $user->id));
    }

    public function test_an_inactive_organization_is_refused(): void
    {
        $org = $this->organization();
        $user = $this->member($org);
        DB::table('base_organizations')->where('id', $org)->update(['active' => false]);

        $this->assertFalse($this->directory->isActiveMember($org, $user->id));
    }

    public function test_an_unknown_or_malformed_organization_is_refused(): void
    {
        $user = User::factory()->create();

        $this->assertFalse($this->directory->isActiveMember((string) Str::uuid(), $user->id));
        $this->assertFalse($this->directory->isActiveMember('pas-un-uuid', $user->id));
    }

    private function organization(): string
    {
        $id = (string) Str::uuid();
        DB::table('base_organizations')->insert(['id' => $id, 'key' => (string) Str::uuid()]);

        return $id;
    }

    private function member(string $organizationId): User
    {
        $user = User::factory()->create();
        DB::table('base_memberships')->insert(['user_id' => $user->id, 'organization_id' => $organizationId]);

        return $user;
    }
}