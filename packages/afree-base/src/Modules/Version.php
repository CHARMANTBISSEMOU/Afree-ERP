<?php

declare(strict_types=1);

namespace Afree\Base\Modules;

use InvalidArgumentException;

/** Version sémantique x.y.z[-préversion]. Les métadonnées de build (+...) sont ignorées. */
final class Version
{
    private function __construct(
        public readonly int $major,
        public readonly int $minor,
        public readonly int $patch,
        public readonly ?string $pre = null,
    ) {}

    public static function parse(string $value): self
    {
        if (! preg_match('/^(\d+)\.(\d+)\.(\d+)(?:-([0-9A-Za-z.-]+))?(?:\+[0-9A-Za-z.-]+)?$/D', trim($value), $m)) {
            throw new InvalidArgumentException('Version invalide : '.$value);
        }

        return new self((int) $m[1], (int) $m[2], (int) $m[3], ($m[4] ?? '') === '' ? null : $m[4]);
    }

    public static function make(int $major, int $minor = 0, int $patch = 0): self
    {
        return new self($major, $minor, $patch);
    }

    /** -1, 0 ou 1. Une préversion est inférieure à la version finale correspondante. */
    public function compare(self $other): int
    {
        $c = [$this->major, $this->minor, $this->patch] <=> [$other->major, $other->minor, $other->patch];
        if ($c !== 0) {
            return $c;
        }
        if ($this->pre === $other->pre) {
            return 0;
        }
        if ($this->pre === null) {
            return 1;
        }
        if ($other->pre === null) {
            return -1;
        }

        return strnatcmp($this->pre, $other->pre) <=> 0;
    }

    public function __toString(): string
    {
        return $this->major.'.'.$this->minor.'.'.$this->patch.($this->pre === null ? '' : '-'.$this->pre);
    }
}
