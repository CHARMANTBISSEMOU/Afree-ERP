<?php

declare(strict_types=1);

namespace Afree\Partners\Tests\Integration\Contracts;

use Afree\Partners\Contracts\Dto\NewCustomerData;
use Afree\Partners\Contracts\Exceptions\DuplicatePartner;
use Afree\Partners\Contracts\Exceptions\PartnerArchived;
use Afree\Partners\Contracts\Services\CustomerCommand;
use Afree\Partners\Domain\Partner\Partner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Tâche E3 : intégration de `CustomerCommand` avec la base (création, doublons et transaction appelante).
 *
 * Concepts POO : hérite du socle PHPUnit/Laravel via `TestCase` et utilise `RefreshDatabase` comme trait.
 */
final class CustomerCommandTest extends TestCase
{
    use RefreshDatabase;

    private string $org;

    /** @var list<string> noms courts des événements émis */
    private array $events = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->org = (string) Str::uuid();
        Event::listen('*', function (string $name): void {
            if (str_starts_with($name, 'Afree\\Partners\\')) {
                $this->events[] = class_basename($name);
            }
        });
    }

    private function command(): CustomerCommand
    {
        return $this->app->make(CustomerCommand::class);
    }

    public function test_customer_is_created_with_reference_and_event(): void
    {
        $summary = $this->command()->create($this->org, new NewCustomerData(name: ' Acacias ', actorUserId: 1, requestId: 'demande-1', taxId: ' m01x '));

        $this->assertSame('CLI-'.now()->year.'-0001', $summary->reference);
        $this->assertSame('Acacias', $summary->name);
        $this->assertSame('M01X', $summary->taxId);
        $this->assertSame(['CustomerCreated'], $this->events);
    }

    public function test_duplicate_customer_is_refused_with_existing_id_and_keeps_numbering(): void
    {
        $existing = Partner::factory()->forOrganization($this->org)->create(['tax_id' => 'M01X']);

        try {
            $this->command()->create($this->org, new NewCustomerData(name: 'Autre', actorUserId: 1, requestId: 'demande-2', taxId: 'm01x'));
            $this->fail('DuplicatePartner attendue.');
        } catch (DuplicatePartner $e) {
            $this->assertSame($existing->id, $e->existingId);
        }
        $this->assertSame(1, Partner::query()->count());
        $this->assertSame(0, DB::table('partners_sequences')->count());
        $this->assertSame([], $this->events);
    }

    public function test_active_supplier_gets_the_customer_role(): void
    {
        $supplier = Partner::factory()->forOrganization($this->org)->supplier()->create(['tax_id' => 'M01X', 'name' => 'Grossiste']);

        $summary = $this->command()->create($this->org, new NewCustomerData(name: 'Autre nom', actorUserId: 1, requestId: 'demande-3', taxId: 'M01X'));

        $this->assertSame($supplier->id, $summary->id);
        $this->assertSame('Grossiste', $summary->name);
        $this->assertSame($supplier->reference, $summary->reference);
        $this->assertTrue($supplier->refresh()->is_customer);
        $this->assertTrue($supplier->is_supplier);
        $this->assertSame(['CustomerCreated', 'SupplierUpdated'], $this->events);
    }

    public function test_archived_partner_is_refused(): void
    {
        Partner::factory()->forOrganization($this->org)->supplier()->archived()->create(['tax_id' => 'M01X']);

        $this->expectException(PartnerArchived::class);
        $this->command()->create($this->org, new NewCustomerData(name: 'Autre', actorUserId: 1, requestId: 'demande-4', taxId: 'M01X'));
    }

    public function test_same_tax_id_in_another_organization_is_allowed(): void
    {
        Partner::factory()->create(['tax_id' => 'M01X']);

        $this->command()->create($this->org, new NewCustomerData(name: 'Acacias', actorUserId: 1, requestId: 'demande-5', taxId: 'M01X'));

        $this->assertSame(2, Partner::query()->count());
    }

    public function test_replaying_a_request_without_tax_id_creates_only_one_customer(): void
    {
        $data = new NewCustomerData(name: 'Prospect', actorUserId: 1, requestId: 'crm:prospect:42:conversion');

        $first = $this->command()->create($this->org, $data);
        $second = $this->command()->create($this->org, $data);

        $this->assertEquals($first, $second);
        $this->assertSame(1, Partner::query()->count());
        $this->assertSame(1, (int) DB::table('partners_sequences')->value('last_number'));
        $this->assertSame(['CustomerCreated'], $this->events);
    }

    public function test_replaying_a_request_for_an_archived_customer_is_refused(): void
    {
        $data = new NewCustomerData(name: 'Prospect', actorUserId: 1, requestId: 'demande-archivee');
        $created = $this->command()->create($this->org, $data);
        Partner::query()->whereKey($created->id)->update(['status' => 'archived', 'archived_at' => now()]);

        $this->expectException(PartnerArchived::class);
        $this->command()->create($this->org, $data);
    }

    public function test_a_refused_request_is_not_remembered(): void
    {
        $existing = Partner::factory()->forOrganization($this->org)->create(['tax_id' => 'M01X']);
        try {
            $this->command()->create($this->org, new NewCustomerData(name: 'Autre', actorUserId: 1, requestId: 'r', taxId: 'M01X'));
            $this->fail('DuplicatePartner attendue.');
        } catch (DuplicatePartner) {
        }
        $existing->forceFill(['tax_id' => null])->save();

        $created = $this->command()->create($this->org, new NewCustomerData(name: 'Autre', actorUserId: 1, requestId: 'r', taxId: 'M01X'));

        $this->assertNotSame($existing->id, $created->id);
    }

    public function test_rollback_of_the_caller_cancels_creation_and_events(): void
    {
        DB::beginTransaction();
        $this->command()->create($this->org, new NewCustomerData(name: 'Acacias', actorUserId: 1, requestId: 'demande-6'));
        DB::rollBack();

        $this->assertSame(0, Partner::query()->count());
        $this->assertSame(0, DB::table('partners_sequences')->count());
        $this->assertSame(0, DB::table('partners_customer_requests')->count());
        $this->assertSame([], $this->events);
    }
}
