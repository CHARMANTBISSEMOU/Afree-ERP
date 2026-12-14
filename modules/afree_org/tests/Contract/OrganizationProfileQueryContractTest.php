<?php

declare(strict_types=1);

namespace Afree\Organisation\Tests\Contract;

use Afree\Organisation\Contracts\Dto\OrganizationLogo;
use Afree\Organisation\Contracts\Dto\OrganizationProfile;
use Afree\Organisation\Contracts\Services\OrganizationProfileQuery;
use Afree\Organisation\Infrastructure\DatabaseOrganizationProfileQuery;
use Afree\Organisation\Testing\InMemoryOrganizationProfileQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class OrganizationProfileQueryContractTest extends TestCase
{
    use RefreshDatabase;

    public function test_container_resolves_public_query_contract(): void
    {
        $query = $this->app->make(OrganizationProfileQuery::class);

        $this->assertInstanceOf(DatabaseOrganizationProfileQuery::class, $query);
    }

    public function test_database_query_returns_null_when_uninitialized_and_default_currency(): void
    {
        $orgId = (string) Str::uuid();
        $query = $this->app->make(OrganizationProfileQuery::class);

        $this->assertNull($query->findByOrganization($orgId));
        $this->assertSame('XAF', $query->currencyFor($orgId));
        $this->assertSame('EUR', $query->currencyFor($orgId, 'EUR'));
    }

    public function test_database_query_returns_only_public_fields_and_isolates_organizations(): void
    {
        $orgA = (string) Str::uuid();
        $orgB = (string) Str::uuid();
        $profileId = (string) Str::uuid();
        $logoId = (string) Str::uuid();
        $now = now();

        DB::table('org_profils')->insert([
            'id' => $profileId,
            'organization_id' => $orgA,
            'raison_sociale' => 'Papeterie du Centre',
            'numero_identification' => 'NIU-DEMO-001',
            'adresse' => 'Avenue Kennedy',
            'pays' => 'Cameroun',
            'ville' => 'Yaoundé',
            'courriel' => 'contact@papeterie.test',
            'telephone' => '+237 690 00 00 00',
            'devise' => 'XAF',
            'latitude' => 3.866700,
            'longitude' => 11.516700,
            'fichier_logo_id' => $logoId,
            'logo_mime' => 'image/png',
            'logo_encode' => base64_encode('secret-binary-data'),
            'cree_le' => $now,
            'modifie_le' => $now,
        ]);

        $query = $this->app->make(OrganizationProfileQuery::class);
        $profile = $query->findByOrganization($orgA);

        $this->assertInstanceOf(OrganizationProfile::class, $profile);
        $this->assertSame($profileId, $profile->id);
        $this->assertSame($orgA, $profile->organizationId);
        $this->assertSame('Papeterie du Centre', $profile->legalName);
        $this->assertSame('NIU-DEMO-001', $profile->taxId);
        $this->assertSame('XAF', $profile->currency);
        $this->assertSame($logoId, $profile->logoFileId);
        $this->assertTrue($profile->hasLogo);
        $this->assertArrayNotHasKey('logo_encode', $profile->toArray());
        $this->assertSame('XAF', $query->currencyFor($orgA));

        // Isolation stricte : l'organisation B ne voit jamais le profil de A.
        $this->assertNull($query->findByOrganization($orgB));

        // Lecture dédiée du logo (ex. Facturation pour impression PDF) + isolation entre A et B.
        $logo = $query->logoFor($orgA);
        $this->assertInstanceOf(OrganizationLogo::class, $logo);
        $this->assertSame($logoId, $logo->fileId);
        $this->assertSame('image/png', $logo->mimeType);
        $this->assertSame('secret-binary-data', $logo->bytes);
        $this->assertSame('data:image/png;base64,'.base64_encode('secret-binary-data'), $logo->dataUri());
        $this->assertNull($query->logoFor($orgB));
    }

    public function test_logo_for_returns_null_when_missing_or_unsupported_mime(): void
    {
        $orgId = (string) Str::uuid();
        $now = now();

        DB::table('org_profils')->insert([
            'id' => (string) Str::uuid(),
            'organization_id' => $orgId,
            'raison_sociale' => 'Sans Logo',
            'devise' => 'XAF',
            'fichier_logo_id' => (string) Str::uuid(),
            'logo_mime' => 'image/svg+xml',
            'logo_encode' => base64_encode('<svg></svg>'),
            'cree_le' => $now,
            'modifie_le' => $now,
        ]);

        $query = $this->app->make(OrganizationProfileQuery::class);
        $this->assertNull($query->logoFor($orgId));
    }

    public function test_in_memory_fake_matches_contract_behavior(): void
    {
        $orgId = (string) Str::uuid();
        $fake = new InMemoryOrganizationProfileQuery();

        $this->assertNull($fake->findByOrganization($orgId));
        $this->assertNull($fake->logoFor($orgId));
        $this->assertSame('XAF', $fake->currencyFor($orgId));

        $dto = new OrganizationProfile(
            id: (string) Str::uuid(),
            organizationId: $orgId,
            legalName: 'Atelier Test',
            taxId: 'TAX-42',
            address: null,
            country: 'Cameroun',
            city: 'Douala',
            email: 'atelier@example.test',
            phone: null,
            currency: 'EUR',
            latitude: null,
            longitude: null,
            logoFileId: null,
            hasLogo: false,
            updatedAt: null,
        );
        $fake->put($dto);

        $fakeLogo = new OrganizationLogo((string) Str::uuid(), 'image/png', 'fake-png-bytes');
        $fake->putLogo($orgId, $fakeLogo);

        $this->assertSame($dto, $fake->findByOrganization($orgId));
        $this->assertSame('EUR', $fake->currencyFor($orgId));
        $this->assertSame($fakeLogo, $fake->logoFor($orgId));
    }
}
