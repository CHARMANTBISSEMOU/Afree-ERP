<?php

declare(strict_types=1);

namespace Afree\Sales\Tests\Support;

use Afree\Sales\Application\Ports\QuoteRepository;
use Afree\Sales\Domain\Quote\Quote;

/** Dépôt en mémoire pour les tests : un devis d'une autre organisation reste introuvable. */
final class InMemoryQuoteRepository implements QuoteRepository
{
    /** @var array<string, Quote> */
    private array $items = [];
    /** @var array<string, int> */
    private array $sequences = [];
    private int $ids = 0;
    public int $saves = 0;

    public function find(string $organizationId, string $id): ?Quote
    {
        $q = $this->items[$id] ?? null;

        return $q !== null && $q->organizationId === $organizationId ? $q : null;
    }

    public function save(Quote $quote): void
    {
        $this->items[$quote->id] = $quote;
        $this->saves++;
    }

    public function nextNumber(string $organizationId, int $year): string
    {
        $key = $organizationId.'/'.$year;
        $this->sequences[$key] = ($this->sequences[$key] ?? 0) + 1;

        return sprintf('DEV-%d-%04d', $year, $this->sequences[$key]);
    }

    public function newId(): string
    {
        return 'q'.(++$this->ids);
    }
}
