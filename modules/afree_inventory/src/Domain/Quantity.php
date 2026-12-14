<?php

declare(strict_types=1);

namespace Afree\Inventory\Domain;

use Afree\Catalog\Contracts\Dto\UnitSummary;
use InvalidArgumentException;

final readonly class Quantity
{
    public const SCALE = 3;
    private const FACTOR = 1000;

    private function __construct(public int $milliUnits) {}

    public static function zero(): self
    {
        return new self(0);
    }

    public static function parse(string|int|float $raw, int $allowedDecimals = self::SCALE, bool $allowZero = false): self
    {
        if (!in_array($allowedDecimals, [0, 1, 2, 3], true)) {
            throw new InvalidArgumentException('Précision d’unité non supportée.');
        }

        $value = is_string($raw) ? trim($raw) : (string) $raw;
        if ($value === '' || !preg_match('/^\d{1,12}(?:\.(\d{1,3}))?$/D', $value, $matches)) {
            throw new InvalidArgumentException('La quantité doit être un nombre positif valide avec au maximum 3 décimales.');
        }

        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        $milli = ((int) $whole) * self::FACTOR + (int) str_pad($fraction, self::SCALE, '0');

        if ($allowedDecimals < self::SCALE) {
            $step = 10 ** (self::SCALE - $allowedDecimals);
            if ($milli % $step !== 0) {
                throw new InvalidArgumentException(
                    $allowedDecimals === 0
                        ? 'Cette unité n’accepte que des quantités entières.'
                        : sprintf('Cette unité accepte au maximum %d décimale(s).', $allowedDecimals)
                );
            }
        }

        if (!$allowZero && $milli <= 0) {
            throw new InvalidArgumentException('La quantité doit être strictement positive.');
        }

        return new self($milli);
    }

    public static function fromDatabase(string|int|float|null $raw): self
    {
        if ($raw === null || $raw === '') {
            return self::zero();
        }

        return self::parse((string) $raw, self::SCALE, allowZero: true);
    }

    public static function fromMilliUnits(int $milliUnits): self
    {
        if ($milliUnits < 0) {
            throw new InvalidArgumentException('La quantité ne peut pas être négative.');
        }

        return new self($milliUnits);
    }

    public static function allowedDecimalsForUnit(?UnitSummary $unit): int
    {
        if ($unit === null) {
            return self::SCALE;
        }

        $code = mb_strtoupper(trim($unit->code), 'UTF-8');
        $integerCodes = array_map(
            static fn (string $c): string => mb_strtoupper(trim($c), 'UTF-8'),
            (array) config('inventory.integer_unit_codes', [])
        );

        return in_array($code, $integerCodes, true) ? 0 : (int) config('inventory.max_decimal_scale', self::SCALE);
    }

    public function add(self $other): self
    {
        return new self($this->milliUnits + $other->milliUnits);
    }

    public function subtract(self $other): self
    {
        $result = $this->milliUnits - $other->milliUnits;
        if ($result < 0) {
            throw new InsufficientStockException('Quantité disponible insuffisante.');
        }

        return new self($result);
    }

    public function availableAfterReserving(self $reserved): self
    {
        return new self(max(0, $this->milliUnits - $reserved->milliUnits));
    }

    public function isZero(): bool
    {
        return $this->milliUnits === 0;
    }

    public function isPositive(): bool
    {
        return $this->milliUnits > 0;
    }

    public function isLessThan(self $other): bool
    {
        return $this->milliUnits < $other->milliUnits;
    }

    public function isLessThanOrEqual(self $other): bool
    {
        return $this->milliUnits <= $other->milliUnits;
    }

    public function toDatabase(): string
    {
        $whole = intdiv($this->milliUnits, self::FACTOR);
        $fraction = $this->milliUnits % self::FACTOR;

        return $whole.'.'.str_pad((string) $fraction, self::SCALE, '0', STR_PAD_LEFT);
    }

    public function display(int $allowedDecimals = self::SCALE): string
    {
        if ($allowedDecimals === 0 && $this->milliUnits % self::FACTOR === 0) {
            return (string) intdiv($this->milliUnits, self::FACTOR);
        }

        $formatted = $this->toDatabase();
        if ($this->milliUnits % self::FACTOR === 0) {
            return (string) intdiv($this->milliUnits, self::FACTOR);
        }

        return rtrim(rtrim($formatted, '0'), '.');
    }
}
