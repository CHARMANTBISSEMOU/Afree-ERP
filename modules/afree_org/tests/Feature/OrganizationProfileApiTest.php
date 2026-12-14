<?php

declare(strict_types=1);

namespace Afree\Organisation\Tests\Feature;

use Afree\Organisation\OrganizationProfileUpdated;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

final class OrganizationProfileApiTest extends TestCase
{
    use RefreshDatabase;

    private function workspace(string $key): string
    {
        $id = (string) Str::uuid();
        DB::table('base_organizations')->insert(['id' => $id, 'key' => $key]);

        return $id;
    }

    private function account(string $orgId, string $role, array $permissions = []): User
    {
        $user = User::factory()->create();
        $membershipId = DB::table('base_memberships')->insertGetId([
            'user_id' => $user->id,
            'organization_id' => $orgId,
        ]);

        DB::table('base_roles')->insertOrIgnore(['code' => $role]);
        $roleId = (int) DB::table('base_roles')->where('code', $role)->value('id');
        DB::table('base_membership_roles')->insert([
            'membership_id' => $membershipId,
            'role_id' => $roleId,
        ]);

        foreach ($permissions as $code) {
            DB::table('base_permissions')->insertOrIgnore(['code' => $code]);
            $permId = (int) DB::table('base_permissions')->where('code', $code)->value('id');
            DB::table('base_role_permissions')->insertOrIgnore([
                'role_id' => $roleId,
                'permission_id' => $permId,
            ]);
        }

        return $user;
    }

    public function test_organization_profile_explains_missing_migration_without_crashing(): void
    {
        $orgId = $this->workspace('recette-schema-org');
        $admin = $this->account($orgId, 'admin');
        Schema::rename('org_profils', 'org_profils_indisponible');

        try {
            $this->actingAs($admin)->withSession(['organization_id' => $orgId])
                ->get('/organisation/profil')
                ->assertStatus(503)
                ->assertSee('Une mise à jour de la base de données est nécessaire.')
                ->assertDontSee('SQLSTATE');
            $this->getJson('/api/v1/org/profile')
                ->assertStatus(503)
                ->assertHeader('Content-Type', 'application/problem+json')
                ->assertJsonPath('status', 503);
        } finally {
            Schema::rename('org_profils_indisponible', 'org_profils');
        }

        $this->getJson('/api/v1/org/profile')->assertOk();
    }

    public function test_guest_cannot_access_org_profile_api(): void
    {
        $this->getJson('/api/v1/org/profile')->assertUnauthorized();
        $this->putJson('/api/v1/org/profile', ['raison_sociale' => 'Test', 'devise' => 'XAF'])->assertUnauthorized();
    }

    public function test_admin_can_read_uninitialized_state_then_save_and_emit_event(): void
    {
        Event::fake([OrganizationProfileUpdated::class]);

        $orgId = $this->workspace('papeterie-api');
        $admin = $this->account($orgId, 'admin');

        $this->actingAs($admin)->withSession(['organization_id' => $orgId])
            ->getJson('/api/v1/org/profile')
            ->assertOk()
            ->assertJson([
                'initialized' => false,
                'data' => null,
            ]);

        $this->actingAs($admin)->withSession(['organization_id' => $orgId])
            ->putJson('/api/v1/org/profile', [
                'raison_sociale' => 'Papeterie API',
                'numero_identification' => 'NIU-API-1',
                'adresse' => 'Rue de la Joie',
                'pays' => 'Cameroun',
                'ville' => 'Douala',
                'courriel' => 'api@papeterie.test',
                'telephone' => '+237 677 00 00 00',
                'devise' => 'XAF',
            ])
            ->assertOk()
            ->assertJson([
                'initialized' => true,
                'data' => [
                    'organization_id' => $orgId,
                    'legal_name' => 'Papeterie API',
                    'tax_id' => 'NIU-API-1',
                    'currency' => 'XAF',
                    'has_logo' => false,
                ],
            ]);

        Event::assertDispatched(OrganizationProfileUpdated::class, static fn (OrganizationProfileUpdated $e): bool => $e->organizationId === $orgId);
        $this->assertDatabaseCount('org_profils', 1);
    }

    public function test_invalid_payload_returns_422(): void
    {
        $orgId = $this->workspace('validation-api');
        $admin = $this->account($orgId, 'admin');

        $this->actingAs($admin)->withSession(['organization_id' => $orgId])
            ->putJson('/api/v1/org/profile', [
                'raison_sociale' => '',
                'courriel' => 'pas-un-email',
                'devise' => 'XXX',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['raison_sociale', 'courriel', 'devise']);
    }

    public function test_read_only_user_cannot_update_and_forged_organization_id_is_ignored(): void
    {
        $orgA = $this->workspace('org-a');
        $orgB = $this->workspace('org-b');

        $adminA = $this->account($orgA, 'admin');
        $readerA = $this->account($orgA, 'lecteur', ['org.profil.lire']);
        $adminB = $this->account($orgB, 'admin');

        // L'admin de B enregistre son profil.
        $this->actingAs($adminB)->withSession(['organization_id' => $orgB])
            ->putJson('/api/v1/org/profile', [
                'raison_sociale' => 'Société B',
                'devise' => 'EUR',
            ])
            ->assertOk();

        // L'admin de A tente de forger organization_id = orgB : ignoré, écrit uniquement dans orgA.
        $this->actingAs($adminA)->withSession(['organization_id' => $orgA])
            ->putJson('/api/v1/org/profile', [
                'organization_id' => $orgB,
                'raison_sociale' => 'Société A',
                'devise' => 'XAF',
            ])
            ->assertOk()
            ->assertJsonPath('data.organization_id', $orgA)
            ->assertJsonPath('data.legal_name', 'Société A');

        // Le profil de B est intact.
        $this->assertDatabaseHas('org_profils', ['organization_id' => $orgB, 'raison_sociale' => 'Société B', 'devise' => 'EUR']);

        // Un lecteur de A peut lire A mais reçoit 403 en écriture.
        $this->actingAs($readerA)->withSession(['organization_id' => $orgA])
            ->getJson('/api/v1/org/profile')
            ->assertOk()
            ->assertJsonPath('data.legal_name', 'Société A');

        $this->actingAs($readerA)->withSession(['organization_id' => $orgA])
            ->putJson('/api/v1/org/profile', [
                'raison_sociale' => 'Tentative',
                'devise' => 'XAF',
            ])
            ->assertForbidden();
    }
}
