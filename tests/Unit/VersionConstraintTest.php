<?php

declare(strict_types=1);

namespace Tests\Unit;

use Afree\Base\Modules\Version;
use Afree\Base\Modules\VersionConstraint;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class VersionConstraintTest extends TestCase
{
    /** @return array<string, array{string, string, bool}> */
    public static function cases(): array
    {
        return [
            'caret ok' => ['^1.0', '1.4.2', true],
            'caret borne haute' => ['^1.0', '2.0.0', false],
            'caret sous la borne basse' => ['^1.2', '1.1.9', false],
            'caret 0.x' => ['^0.2.3', '0.2.9', true],
            'caret 0.x exclut 0.3' => ['^0.2.3', '0.3.0', false],
            'caret 0.0.x' => ['^0.0.3', '0.0.4', false],
            'tilde' => ['~1.2.3', '1.2.9', true],
            'tilde exclut minor suivante' => ['~1.2.3', '1.3.0', false],
            'tilde partiel' => ['~1.2', '1.2.0', true],
            'plage' => ['>=1.0.0 <2.0.0', '1.9.9', true],
            'plage hors' => ['>=1.0.0 <2.0.0', '2.0.0', false],
            'virgule' => ['>=1.0, <1.5', '1.4.0', true],
            'ou' => ['^1.0 || ^3.0', '3.1.0', true],
            'ou hors' => ['^1.0 || ^3.0', '2.5.0', false],
            'joker' => ['1.2.*', '1.2.7', true],
            'joker hors' => ['1.2.*', '1.3.0', false],
            'exact' => ['1.4.0', '1.4.0', true],
            'exact hors' => ['1.4.0', '1.4.1', false],
            'tout' => ['*', '9.9.9', true],
            'préversion avant finale' => ['>=1.0.0', '1.0.0-beta.1', false],
            'strictement supérieur partiel' => ['>1.2', '1.3.0', true],
        ];
    }

    #[DataProvider('cases')]
    public function test_constraints(string $constraint, string $version, bool $expected): void
    {
        self::assertSame($expected, VersionConstraint::parse($constraint)->satisfiedBy($version));
    }

    public function test_invalid_constraints_are_rejected(): void
    {
        foreach (['', 'abc', '^', '1.x.3', '>=', '^1.0 ||'] as $bad) {
            self::assertFalse(VersionConstraint::isValid($bad), $bad);
        }
    }

    public function test_version_parsing_and_ordering(): void
    {
        self::assertSame(-1, Version::parse('1.9.9')->compare(Version::parse('1.10.0')));
        self::assertSame(1, Version::parse('1.0.0')->compare(Version::parse('1.0.0-rc.1')));
        self::assertSame('2.0.1-beta', (string) Version::parse('2.0.1-beta+build5'));
        $this->expectException(InvalidArgumentException::class);
        Version::parse('1.0');
    }
}
