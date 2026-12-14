<?php

declare(strict_types=1);

namespace Afree\Sales\Application\Ports;

use Afree\Sales\Domain\Quote\Quote;

/** Port de persistance des devis. Toute lecture est limitée à une organisation. */
interface QuoteRepository
{
    /** Renvoie null pour un devis inconnu ou d'une autre organisation. */
    public function find(string $organizationId, string $id): ?Quote;

    public function save(Quote $quote): void;

    /** Numéro suivant, unique par organisation et par année (ex. DEV-2026-0001). */
    public function nextNumber(string $organizationId, int $year): string;

    public function newId(): string;
}
