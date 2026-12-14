<?php

declare(strict_types=1);

namespace Afree\Sales\Tests\Unit;

use Afree\Partners\Contracts\Dto\AddressSummary;
use Afree\Partners\Contracts\Dto\CustomerSummary;
use Afree\Partners\Contracts\Dto\PartnerStatus;
use Afree\Partners\Contracts\Exceptions\PartnerArchived;
use Afree\Partners\Contracts\Exceptions\PartnerNotFound;
use Afree\Sales\Application\CustomerSnapshotter;
use Afree\Sales\Tests\Support\FakeCustomers;
use PHPUnit\Framework\TestCase;

final class CustomerSnapshotterTest extends TestCase
{
    private function customer(string $id, PartnerStatus $status = PartnerStatus::Active): CustomerSummary
    {
        return new CustomerSummary(
            $id, 'CLI-2026-0001', 'Papeterie Moderne', 'M012345678901A', null, null, $status,
            'term-1', 30,
            new AddressSummary('12 rue de la Paix', null, 'Douala', 'Littoral', null, 'CM'),
        );
    }

    public function test_copie_les_donnees_du_client(): void
    {
        $fake = new FakeCustomers();
        $fake->add('org-A', $this->customer('c1'));

        $s = (new CustomerSnapshotter($fake))->snapshot('org-A', 'c1');

        $this->assertSame('c1', $s->customerId);
        $this->assertSame('CLI-2026-0001', $s->reference);
        $this->assertSame('Papeterie Moderne', $s->name);
        $this->assertSame('M012345678901A', $s->taxId);
        $this->assertSame(30, $s->paymentTermDays);
        $this->assertSame('Douala', $s->billingAddress['city']);
        $this->assertSame('CM', $s->billingAddress['country']);
    }

    public function test_client_sans_adresse(): void
    {
        $fake = new FakeCustomers();
        $fake->add('org-A', new CustomerSummary('c2', 'CLI-2026-0002', 'Client B', null, null, null, PartnerStatus::Active));

        $s = (new CustomerSnapshotter($fake))->snapshot('org-A', 'c2');

        $this->assertSame(null, $s->billingAddress);
        $this->assertSame(null, $s->paymentTermDays);
    }

    public function test_client_d_une_autre_entreprise_introuvable(): void
    {
        $fake = new FakeCustomers();
        $fake->add('org-A', $this->customer('c1'));

        $this->expectException(PartnerNotFound::class);
        (new CustomerSnapshotter($fake))->snapshot('org-B', 'c1');
    }

    public function test_client_archive_refuse(): void
    {
        $fake = new FakeCustomers();
        $fake->add('org-A', $this->customer('c1', PartnerStatus::Archived));

        $this->expectException(PartnerArchived::class);
        (new CustomerSnapshotter($fake))->snapshot('org-A', 'c1');
    }

    public function test_client_inconnu(): void
    {
        $this->expectException(PartnerNotFound::class);
        (new CustomerSnapshotter(new FakeCustomers()))->snapshot('org-A', 'nope');
    }
}
