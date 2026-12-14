<?php

declare(strict_types=1);

namespace Afree\Reporting\Domain\Alert;

use InvalidArgumentException;

/** Réglage d'une règle d'alerte pour une organisation (seuil, délai de grâce, règle active ou non). */
final readonly class AlertRuleSetting
{
    public const DEFAULT_LOW_STOCK_THRESHOLD = '10.000';

    private function __construct(
        public string $organizationId,
        public string $code,
        public ?string $threshold,
        public int $graceDays,
        public bool $isActive,
    ) {}

    /** @return list<string> */
    public static function knownCodes(): array
    {
        return [LowStockRule::CODE, OverdueInvoiceRule::CODE];
    }

    /** Réglage utilisé tant que l'organisation n'a rien configuré. */
    public static function defaultFor(string $organizationId, string $code): self
    {
        return self::of(
            $organizationId,
            $code,
            $code === LowStockRule::CODE ? self::DEFAULT_LOW_STOCK_THRESHOLD : null,
            0,
            true,
        );
    }

    public static function of(string $organizationId, string $code, ?string $threshold, int $graceDays, bool $isActive): self
    {
        if (! in_array($code, self::knownCodes(), true)) {
            throw new InvalidArgumentException('Règle d\'alerte inconnue : '.$code);
        }

        if ($code === LowStockRule::CODE) {
            if ($threshold === null || ! is_numeric($threshold)) {
                throw new InvalidArgumentException('Le seuil de stock est obligatoire et doit être un nombre.');
            }
            if (bccomp($threshold, '0', 3) < 0) {
                throw new InvalidArgumentException('Le seuil de stock ne peut pas être négatif.');
            }
            $threshold = bcadd($threshold, '0', 3);
        } else {
            $threshold = null;
        }

        if ($graceDays < 0 || $graceDays > 365) {
            throw new InvalidArgumentException('Le délai de grâce doit être compris entre 0 et 365 jours.');
        }

        return new self($organizationId, $code, $threshold, $graceDays, $isActive);
    }
}
