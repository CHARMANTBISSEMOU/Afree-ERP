<?php

declare(strict_types=1);

namespace Afree\Sales\Tests\Support;

use Afree\Partners\Contracts\Dto\CustomerSummary;
use Afree\Partners\Contracts\Dto\PartnerStatus;
use Afree\Partners\Contracts\Exceptions\PartnerArchived;
use Afree\Partners\Contracts\Exceptions\PartnerNotFound;
use Afree\Partners\Contracts\Services\CustomerQuery;

/** Double de test local : respecte les règles du contrat (organisation, archivé). */
final class FakeCustomers implements CustomerQuery
{
    /** @var array<string, array{0: string, 1: CustomerSummary}> */
    public array $rows = [];

    public function add(string $org, CustomerSummary $c): void
    {
        $this->rows[$c->id] = [$org, $c];
    }

    public function findById(string $organizationId, string $id): ?CustomerSummary
    {
        $row = $this->rows[$id] ?? null;

        return $row !== null && $row[0] === $organizationId ? $row[1] : null;
    }

    public function exists(string $organizationId, string $id): bool
    {
        return $this->findById($organizationId, $id) !== null;
    }

    public function requireActive(string $organizationId, string $id): CustomerSummary
    {
        $c = $this->findById($organizationId, $id) ?? throw new PartnerNotFound($id);
        if ($c->status === PartnerStatus::Archived) {
            throw new PartnerArchived($id);
        }

        return $c;
    }
}
