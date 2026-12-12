<?php

declare(strict_types=1);

namespace Afree\Partners\Tests\Feature\Partner;

use Afree\Partners\Application\Partner\Actor;
use Afree\Partners\Application\Partner\CreatePartner;
use Afree\Partners\Application\Partner\PartnerInput;
use Afree\Partners\Domain\Partner\Events\CustomerArchived;
use Afree\Partners\Domain\Partner\Events\CustomerCreated;
use Afree\Partners\Domain\Partner\Events\CustomerReactivated;
use Afree\Partners\Domain\Partner\Events\PartnerEvent;
use Afree\Partners\Domain\Partner\Events\SupplierArchived;
use Afree\Partners\Domain\Partner\Events\SupplierReactivated;
use Afree\Partners\Domain\Partner\Partner;
use Afree\Partners\Tests\Support\PartnersTestHelpers;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

/** Tâche A5 : archiver, réactiver, événements publiés après commit.
 *
 * Concepts POO / PHP utilisés :
 * - Héritage : la classe de test hérite de Tests\TestCase (application Laravel démarrée) puis de PHPUnit\Framework\TestCase.
 * - Traits RefreshDatabase et PartnersTestHelpers : base vide pour chaque test et méthodes d'aide partagées.
 * - setUp() : redéfinition appelée avant chaque test ; parent::setUp() doit être appelé en premier.
 * - Chaque méthode test_… est un scénario indépendant ; les assert…() comparent le résultat obtenu au résultat attendu.
 */
final class ArchivePartnerTest extends TestCase
{
    use PartnersTestHelpers;
    use RefreshDatabase;

    private string $org;

    /** @var list<PartnerEvent> événements réellement reçus par un écouteur */
    private array $received = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->org = $this->organization();
        foreach ($this->allPartnerPermissions() as $code) {
            $this->declarePermission($code);
        }
        foreach ([CustomerCreated::class, CustomerArchived::class, SupplierArchived::class, CustomerReactivated::class, SupplierReactivated::class] as $class) {
            Event::listen($class, function (PartnerEvent $event): void {
                $this->received[] = $event;
            });
        }
    }

    /** @return list<string> */
    private function names(): array
    {
        return array_map(static fn (PartnerEvent $e) => $e->name(), $this->received);
    }

    public function test_mixed_partner_archive_and_reactivate_emit_both_roles(): void
    {
        $partner = Partner::factory()->both()->forOrganization($this->org)->create();
        $user = $this->memberWith($this->org, ['partners.customer.read', 'partners.customer.archive', 'partners.supplier.archive']);
        $this->actAs($user, $this->org)->withHeader('X-Correlation-Id', $corr = (string) Str::uuid());

        $this->post('/espace/afree_partners/fiche/'.$partner->id.'/archiver')
            ->assertRedirect(route('partners.show', $partner->id))->assertSessionHas('module_status', 'Fiche '.$partner->reference.' archivée.');
        $partner->refresh();
        $this->assertTrue($partner->isArchived());
        $this->assertNotNull($partner->archived_at);
        $this->assertSame(['partners.customer.archived', 'partners.supplier.archived'], $this->names());

        $payload = $this->received[0]->toArray();
        $this->assertSame('partners.customer.archived', $payload['event']);
        $this->assertSame(1, $payload['version']);
        $this->assertSame($partner->id, $payload['customerId']);
        $this->assertSame($partner->reference, $payload['reference']);
        $this->assertSame($partner->name, $payload['name']);
        $this->assertSame($this->org, $payload['organizationId']);
        $this->assertSame($corr, $payload['correlationId']);
        $this->assertArrayHasKey('archivedAt', $payload);
        $this->assertTrue(Str::isUuid($payload['eventId']));
        $this->assertSame($partner->id, $this->received[1]->toArray()['supplierId']);

        // Archiver deux fois ne fait rien de plus ; la fiche reste lisible (jamais supprimée).
        $this->postJson('/espace/afree_partners/fiche/'.$partner->id.'/archiver')->assertOk()->assertJsonPath('data.status', 'archived');
        $this->assertCount(2, $this->received);
        $this->get('/espace/afree_partners/fiche/'.$partner->id)->assertOk()
            ->assertSee('Cette fiche est archivée depuis le')->assertSee(route('partners.reactivate', $partner->id), false)
            ->assertDontSee(route('partners.edit', $partner->id), false);
        $this->assertSame(1, Partner::query()->count());

        $this->postJson('/espace/afree_partners/fiche/'.$partner->id.'/reactiver')->assertOk()
            ->assertJsonPath('data.status', 'active')->assertJsonPath('data.archived_at', null);
        $this->assertSame(['partners.customer.reactivated', 'partners.supplier.reactivated'], array_slice($this->names(), 2));
    }

    public function test_archive_requires_the_right_for_every_role(): void
    {
        $partner = Partner::factory()->both()->forOrganization($this->org)->create();
        $this->actAs($this->memberWith($this->org, ['partners.customer.archive']), $this->org)
            ->post('/espace/afree_partners/fiche/'.$partner->id.'/archiver')->assertForbidden();
        $this->post('/espace/afree_partners/fiche/'.$partner->id.'/reactiver')->assertForbidden();
        $this->assertFalse($partner->fresh()->isArchived());
        $this->assertSame([], $this->received);
    }

    public function test_nothing_is_emitted_when_the_transaction_rolls_back(): void
    {
        $user = $this->memberWith($this->org, []);
        try {
            DB::transaction(function () use ($user): void {
                $this->app->make(CreatePartner::class)->handle(
                    PartnerInput::fromArray(['kind' => 'company', 'name' => 'Annulée', 'is_customer' => true]),
                    new Actor($this->org, $user->id, (string) Str::uuid7()),
                );
                throw new RuntimeException('échec après la création');
            });
        } catch (RuntimeException) {
        }
        $this->assertSame([], $this->received);
        $this->assertSame(0, Partner::query()->count());

        $this->app->make(CreatePartner::class)->handle(
            PartnerInput::fromArray(['kind' => 'company', 'name' => 'Validée', 'is_customer' => true]),
            new Actor($this->org, $user->id, (string) Str::uuid7()),
        );
        $this->assertSame(['partners.customer.created'], $this->names());
        $this->assertNull($this->received[0]->toArray()['categoryId'] ?? null);
    }

    public function test_events_are_dispatched_after_commit(): void
    {
        $this->assertContains(ShouldDispatchAfterCommit::class, class_implements(CustomerArchived::class));
    }
}
