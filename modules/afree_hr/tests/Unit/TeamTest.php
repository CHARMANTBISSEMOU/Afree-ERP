<?php

declare(strict_types=1);

namespace Afree\Hr\Tests\Unit;

use Afree\Hr\Domain\Exceptions\TeamRuleViolation;
use Afree\Hr\Domain\Team;
use PHPUnit\Framework\TestCase;

/**
 * Concepts PHPUnit utilisés :
 * - Un test unitaire n'utilise ni la base de données ni Laravel : il vérifie seulement les règles de la classe.
 * - Chaque méthode test_... vérifie un comportement précis.
 * - Un test d'erreur vérifie que la bonne exception, avec le bon code hr.motif, est levée.
 */
final class TeamTest extends TestCase
{
    public function test_team_is_created_with_a_trimmed_name(): void
    {
        $team = Team::create('t1', 'o1', 'd1', '  Support  ');

        $this->assertSame('t1', $team->id());
        $this->assertSame('o1', $team->organizationId());
        $this->assertSame('d1', $team->departmentId());
        $this->assertSame('Support', $team->name());
        $this->assertNull($team->description());
        $this->assertNull($team->leadUserId());
    }

    public function test_name_is_required(): void
    {
        $this->assertViolation('hr.team_name_required', fn () => Team::create('t1', 'o1', 'd1', ''));
        $this->assertViolation('hr.team_name_required', fn () => Team::create('t1', 'o1', 'd1', '   '));
    }

    public function test_name_accepts_150_characters_but_not_151(): void
    {
        $team = Team::create('t1', 'o1', 'd1', str_repeat('a', 150));
        $this->assertSame(150, mb_strlen($team->name()));

        $this->assertViolation(
            'hr.team_name_too_long',
            fn () => Team::create('t1', 'o1', 'd1', str_repeat('a', 151))
        );
    }

    public function test_department_is_required(): void
    {
        $this->assertViolation('hr.team_department_required', fn () => Team::create('t1', 'o1', '', 'Support'));
        $this->assertViolation('hr.team_department_required', fn () => Team::create('t1', 'o1', '  ', 'Support'));
    }

    public function test_team_can_move_to_another_department(): void
    {
        $team = Team::create('t1', 'o1', 'd1', 'Support');

        $team->moveToDepartment('d2');
        $this->assertSame('d2', $team->departmentId());

        $this->assertViolation('hr.team_department_required', fn () => $team->moveToDepartment(' '));
        $this->assertSame('d2', $team->departmentId());
    }

    public function test_blank_description_is_stored_as_null(): void
    {
        $team = Team::create('t1', 'o1', 'd1', 'Support', '   ');
        $this->assertNull($team->description());

        $team->describe('  Aide aux clients  ');
        $this->assertSame('Aide aux clients', $team->description());

        $team->describe(null);
        $this->assertNull($team->description());
    }

    public function test_rename_applies_the_same_rules_as_creation(): void
    {
        $team = Team::create('t1', 'o1', 'd1', 'Support');

        $team->rename('  Assistance ');
        $this->assertSame('Assistance', $team->name());

        $this->assertViolation('hr.team_name_required', fn () => $team->rename('  '));
        $this->assertSame('Assistance', $team->name());
    }

    public function test_name_key_ignores_case(): void
    {
        $a = Team::create('t1', 'o1', 'd1', 'Support');
        $b = Team::create('t2', 'o1', 'd1', 'SUPPORT');
        $c = Team::create('t3', 'o1', 'd1', 'ÉQUIPE');

        $this->assertSame($a->nameKey(), $b->nameKey());
        $this->assertSame('équipe', $c->nameKey());
    }

    public function test_lead_can_be_assigned_and_removed(): void
    {
        $team = Team::create('t1', 'o1', 'd1', 'Support', null, 7);
        $this->assertSame(7, $team->leadUserId());

        $team->assignLead(12);
        $this->assertSame(12, $team->leadUserId());

        $team->assignLead(null);
        $this->assertNull($team->leadUserId());
    }

    private function assertViolation(string $expectedCode, callable $action): void
    {
        try {
            $action();
        } catch (TeamRuleViolation $e) {
            $this->assertSame($expectedCode, $e->errorCode());

            return;
        }

        $this->fail("L'exception {$expectedCode} aurait dû être levée.");
    }
}