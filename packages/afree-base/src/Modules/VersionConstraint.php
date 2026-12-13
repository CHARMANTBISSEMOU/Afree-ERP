<?php

declare(strict_types=1);

namespace Afree\Base\Modules;

use InvalidArgumentException;

/**
 * Contrainte de version : ^1.0, ~1.2, >=1.0.0 <2.0.0, 1.2.*, 1.4.0, *, et « || » pour une alternative.
 * Plusieurs comparateurs séparés par un espace ou une virgule se cumulent.
 */
final class VersionConstraint
{
    /** @param list<list<array{string, Version}>> $alternatives chaque alternative est une liste de [opérateur, version] */
    private function __construct(private readonly array $alternatives, private readonly string $source) {}

    public static function parse(string $constraint): self
    {
        $source = trim($constraint);
        if ($source === '') {
            throw new InvalidArgumentException('Contrainte de version vide');
        }
        $alternatives = [];
        foreach (explode('||', $source) as $part) {
            $tokens = preg_split('/[\s,]+/', trim($part), -1, PREG_SPLIT_NO_EMPTY) ?: [];
            if ($tokens === []) {
                throw new InvalidArgumentException('Contrainte de version invalide : '.$constraint);
            }
            $set = [];
            foreach ($tokens as $token) {
                array_push($set, ...self::comparators($token, $constraint));
            }
            $alternatives[] = $set;
        }

        return new self($alternatives, $source);
    }

    public static function isValid(string $constraint): bool
    {
        try {
            self::parse($constraint);

            return true;
        } catch (InvalidArgumentException) {
            return false;
        }
    }

    public function satisfiedBy(Version|string $version): bool
    {
        $v = $version instanceof Version ? $version : Version::parse($version);
        foreach ($this->alternatives as $set) {
            foreach ($set as [$op, $bound]) {
                if (! self::holds($op, $v->compare($bound))) {
                    continue 2;
                }
            }

            return true;
        }

        return false;
    }

    public function __toString(): string
    {
        return $this->source;
    }

    /** @return list<array{string, Version}> */
    private static function comparators(string $token, string $whole): array
    {
        if ($token === '*' || strtolower($token) === 'x') {
            return [['>=', Version::make(0)]];
        }
        if (! preg_match('/^(\^|~|>=|<=|>|<|=)?v?(\d+)(?:\.(\d+|[xX*]))?(?:\.(\d+|[xX*]))?(-[0-9A-Za-z.-]+)?$/D', $token, $m)) {
            throw new InvalidArgumentException('Contrainte de version invalide : '.$whole);
        }
        $op = $m[1] ?? '';
        $major = (int) $m[2];
        $minorRaw = $m[3] ?? null;
        $patchRaw = $m[4] ?? null;
        $minorFree = $minorRaw === null || in_array(strtolower($minorRaw), ['x', '*'], true);
        $patchFree = $patchRaw === null || in_array(strtolower($patchRaw), ['x', '*'], true);
        if ($minorFree && ! $patchFree) {
            throw new InvalidArgumentException('Contrainte de version invalide : '.$whole);
        }
        $minor = $minorFree ? 0 : (int) $minorRaw;
        $patch = $patchFree ? 0 : (int) $patchRaw;
        $low = Version::make($major, $minor, $patch);

        return match ($op) {
            '^' => [['>=', $low], ['<', match (true) {
                $major > 0 || $minorFree => Version::make($major + 1),
                $minor > 0 || $patchFree => Version::make(0, $minor + 1),
                default => Version::make(0, 0, $patch + 1),
            }]],
            '~' => [['>=', $low], ['<', $minorFree ? Version::make($major + 1) : Version::make($major, $minor + 1)]],
            '>=' => [['>=', $low]],
            '>' => $minorFree || $patchFree
                ? [['>=', $minorFree ? Version::make($major + 1) : Version::make($major, $minor + 1)]]
                : [['>', $low]],
            '<=' => $minorFree || $patchFree
                ? [['<', $minorFree ? Version::make($major + 1) : Version::make($major, $minor + 1)]]
                : [['<=', $low]],
            '<' => [['<', $low]],
            default => $minorFree
                ? [['>=', $low], ['<', Version::make($major + 1)]]
                : ($patchFree
                    ? [['>=', $low], ['<', Version::make($major, $minor + 1)]]
                    : [['==', $low]]),
        };
    }

    private static function holds(string $op, int $cmp): bool
    {
        return match ($op) {
            '>=' => $cmp >= 0,
            '>' => $cmp > 0,
            '<=' => $cmp <= 0,
            '<' => $cmp < 0,
            default => $cmp === 0,
        };
    }
}
