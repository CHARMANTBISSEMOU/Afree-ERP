<?php

declare(strict_types=1);

namespace Afree\Partners\Tests\Feature\Referential;

use Afree\Partners\Application\Partner\Actor;
use Afree\Partners\Application\Referential\AssignSalesRep;
use Afree\Partners\Application\Referential\SalesRepOption;
use Afree\Partners\Application\Referential\UserDirectoryGateway;
use Afree\Partners\Domain\Partner\Partner;
use Afree\Partners\Infrastructure\Referential\NullUserDirectory;
use Afree\Partners\Listeners\UnassignDeactivatedSalesRep;
use Afree\Partners\Tests\Support\PartnersTestHelpers;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Tests du responsable commercial optionnel et du repli NullUserDirectory (tâche B5, issue #91).
 */
final class SalesRepTest extends TestCase
{
    use PartnersTestHelpers;
    use RefreshDatabase;

    private string $org;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->setLocale('fr');
        $this->org = $this->organization();
    }

    public function test_null_user_directory_hides_field_without_error(): void
    {
        $directory = new NullUserDirectory;
        $this->assertFalse($directory->isAvailable());
        $this->assertSame([], $directory->listActiveUsers($this->org));
        $this->assertFalse($directory->existsInOrganization($this->org, 42));

        $partner = Partner::factory()->forOrganization($this->org)->create();
        $html = trim(view('partners::referentiels._champ_responsable', [
            'partner' => $partner,
            'organizationId' => $this->org,
            'userDirectory' => $directory,
        ])->render());

        $this->assertSame('', $html);

        // AssignSalesRep ne plante pas et laisse sales_rep_user_id à null quand l'annuaire est absent.
        $useCase = new AssignSalesRep($directory);
        $result = $useCase->handle($partner, 42, new Actor($this->org, 1, 'corr-1'));
        $this->assertNull($result->fresh()->sales_rep_user_id);
    }

    public function test_active_user_directory_renders_selector_and_assigns_sales_rep(): void
    {
        $orgId = $this->org;
        $fakeDirectory = new class($orgId) implements UserDirectoryGateway
        {
            public function __construct(private readonly string $orgId) {}

            public function isAvailable(): bool
            {
                return true;
            }

            public function listActiveUsers(string $organizationId): array
            {
                return $organizationId === $this->orgId
                    ? [new SalesRepOption(7, 'Awa Kom', 'awa@demo.test')]
                    : [];
            }

            public function existsInOrganization(string $organizationId, int $userId): bool
            {
                return $organizationId === $this->orgId && $userId === 7;
            }
        };

        $partner = Partner::factory()->forOrganization($this->org)->create();
        $html = view('partners::referentiels._champ_responsable', [
            'partner' => $partner,
            'organizationId' => $this->org,
            'userDirectory' => $fakeDirectory,
        ])->render();

        $this->assertStringContainsString('Responsable commercial', $html);
        $this->assertStringContainsString('Awa Kom', $html);

        $useCase = new AssignSalesRep($fakeDirectory);
        $useCase->handle($partner, 7, new Actor($this->org, 1, 'corr-2'));
        $this->assertSame(7, $partner->fresh()->sales_rep_user_id);

        // Utilisateur inconnu dans l'organisation -> refusé.
        $this->expectException(DomainException::class);
        $useCase->handle($partner, 999, new Actor($this->org, 1, 'corr-3'));
    }

    public function test_listener_unassigns_deactivated_sales_rep_idempotently_and_per_organization(): void
    {
        $otherOrg = $this->organization();
        $p1 = Partner::factory()->forOrganization($this->org)->create(['sales_rep_user_id' => 12]);
        $p2 = Partner::factory()->forOrganization($this->org)->create(['sales_rep_user_id' => 15]);
        $foreign = Partner::factory()->forOrganization($otherOrg)->create(['sales_rep_user_id' => 12]);

        $event = new class($this->org, 12)
        {
            public function __construct(public readonly string $organizationId, public readonly int $userId) {}
        };

        $listener = new UnassignDeactivatedSalesRep;
        $updated = $listener->handle($event);

        $this->assertSame(1, $updated);
        $this->assertNull($p1->fresh()->sales_rep_user_id);
        $this->assertSame(15, $p2->fresh()->sales_rep_user_id);
        $this->assertSame(12, $foreign->fresh()->sales_rep_user_id);

        // Idempotence : un second appel ne modifie rien et ne lève aucune erreur.
        $this->assertSame(0, $listener->handle($event));
    }
}
