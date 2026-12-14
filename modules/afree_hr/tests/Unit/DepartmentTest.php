<?php

declare(strict_types=1);

namespace Afree\Hr\Tests\Unit;

use Afree\Hr\Domain\Department;
use Afree\Hr\Domain\Exceptions\DepartmentRuleViolation;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

/**
 * Concepts PHPUnit utilisés :
 * - Un test unitaire n'utilise ni la base de données ni Laravel : il vérifie seulement les règles de la classe.
 * - Chaque méthode test_... vérifie un comportement précis.
 * - Un test d'erreur vérifie que la bonne exception, avec le bon code hr.motif, est levée.
 */
final class DepartmentTest extends TestCase
{
    public function test_department_is_created_with_a_trimmed_name(): void
    {
        $department = Department::create('d1', 'o1', '  Ventes  ');

        $this->assertSame('d1', $department->id());
        $this->assertSame('o1', $department->organizationId());
        $this->assertSame('Ventes', $department->name());
        $this->assertNull($department->description());
        $this->assertNull($department->managerUserId());
        $this->assertFalse($department->isDeleted());
    }

    public function test_name_is_required(): void
    {
        $this->assertViolation('hr.department_name_required', fn () => Department::create('d1', 'o1', ''));
        $this->assertViolation('hr.department_name_required', fn () => Department::create('d1', 'o1', '   '));
    }

    public function test_name_accepts_150_characters_but_not_151(): void
    {
        $department = Department::create('d1', 'o1', str_repeat('a', 150));
        $this->assertSame(150, mb_strlen($department->name()));

        $this->assertViolation(
            'hr.department_name_too_long',
            fn () => Department::create('d1', 'o1', str_repeat('a', 151))
        );
    }

    public function test_blank_description_is_stored_as_null(): void
    {
        $department = Department::create('d1', 'o1', 'Ventes', '   ');
        $this->assertNull($department->description());

        $department->describe('  Équipe commerciale  ');
        $this->assertSame('Équipe commerciale', $department->description());

        $department->describe(null);
        $this->assertNull($department->description());
    }

    public function test_rename_applies_the_same_rules_as_creation(): void
    {
        $department = Department::create('d1', 'o1', 'Ventes');

        $department->rename('  Commercial ');
        $this->assertSame('Commercial', $department->name());

        $this->assertViolation('hr.department_name_required', fn () => $department->rename('  '));
        $this->assertSame('Commercial', $department->name());
    }

    public function test_name_key_ignores_case(): void
    {
        $a = Department::create('d1', 'o1', 'Ventes');
        $b = Department::create('d2', 'o1', 'VENTES');
        $c = Department::create('d3', 'o1', 'ÉQUIPE');

        $this->assertSame($a->nameKey(), $b->nameKey());
        $this->assertSame('équipe', $c->nameKey());
    }

    public function test_manager_can_be_assigned_and_removed(): void
    {
        $department = Department::create('d1', 'o1', 'Ventes', null, 7);
        $this->assertSame(7, $department->managerUserId());

        $department->assignManager(12);
        $this->assertSame(12, $department->managerUserId());

        $department->assignManager(null);
        $this->assertNull($department->managerUserId());
    }

    public function test_delete_is_logical_and_only_possible_once(): void
    {
        $department = Department::create('d1', 'o1', 'Ventes');
        $at = new DateTimeImmutable('2026-12-12 10:00:00');

        $department->delete($at);

        $this->assertTrue($department->isDeleted());
        $this->assertSame($at, $department->deletedAt());
        $this->assertSame('Ventes', $department->name());

        $this->assertViolation('hr.department_already_deleted', fn () => $department->delete($at));
    }

    private function assertViolation(string $expectedCode, callable $action): void
    {
        try {
            $action();
        } catch (DepartmentRuleViolation $e) {
            $this->assertSame($expectedCode, $e->errorCode());

            return;
        }

        $this->fail("L'exception {$expectedCode} aurait dû être levée.");
    }
}