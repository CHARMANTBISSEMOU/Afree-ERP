<?php

declare(strict_types=1);

namespace Afree\Hr\Tests\Contract;

use Afree\Hr\Contracts\Events\DepartmentCreated;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use PHPUnit\Framework\TestCase;

/**
 * Concepts PHPUnit utilisés :
 * - Un test de contrat vérifie ce que les autres modules peuvent compter retrouver :
 *   le nom public de l'événement, sa version, et les clés de son contenu.
 * - assertMatchesRegularExpression vérifie qu'un texte respecte un motif (ici, le format de la date).
 */
final class DepartmentCreatedTest extends TestCase
{
    public function test_event_has_a_public_name_and_a_version(): void
    {
        $event = new DepartmentCreated('o1', 'c1', 'd1', 'Ventes');

        $this->assertSame('hr.department.created', $event->name());
        $this->assertSame(1, $event->version);
    }

    public function test_event_is_only_emitted_after_commit(): void
    {
        $event = new DepartmentCreated('o1', 'c1', 'd1', 'Ventes');

        $this->assertInstanceOf(ShouldDispatchAfterCommit::class, $event);
    }

    public function test_event_payload_contains_the_expected_keys(): void
    {
        $event = new DepartmentCreated('o1', 'c1', 'd1', 'Ventes', 7);
        $payload = $event->toArray();

        $this->assertSame('hr.department.created', $payload['event']);
        $this->assertSame('o1', $payload['organizationId']);
        $this->assertSame('c1', $payload['correlationId']);
        $this->assertSame('d1', $payload['departmentId']);
        $this->assertSame('Ventes', $payload['name']);
        $this->assertSame(7, $payload['managerUserId']);
    }

    public function test_missing_manager_is_left_out_of_the_payload(): void
    {
        $payload = (new DepartmentCreated('o1', 'c1', 'd1', 'Ventes'))->toArray();

        $this->assertArrayNotHasKey('managerUserId', $payload);
    }

    public function test_each_event_has_its_own_id_and_a_utc_date(): void
    {
        $a = new DepartmentCreated('o1', 'c1', 'd1', 'Ventes');
        $b = new DepartmentCreated('o1', 'c1', 'd1', 'Ventes');

        $this->assertNotSame($a->eventId, $b->eventId);
        $this->assertMatchesRegularExpression(
            '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{6}Z$/',
            $a->occurredAt
        );
    }
}