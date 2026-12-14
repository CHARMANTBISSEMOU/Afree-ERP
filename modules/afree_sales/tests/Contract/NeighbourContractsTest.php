<?php

declare(strict_types=1);

namespace Afree\Sales\Tests\Contract;

use Afree\Catalog\Contracts\Dto\ApplicablePrice;
use Afree\Catalog\Contracts\Dto\ProductSummary;
use Afree\Catalog\Contracts\Dto\TaxRateSummary;
use Afree\Catalog\Contracts\Dto\UnitSummary;
use Afree\Catalog\Tests\CatalogContractDouble;
use Afree\Partners\Contracts\Exceptions\PartnerArchived;
use Afree\Partners\Contracts\Exceptions\PartnerNotFound;
use Afree\Partners\Testing\InMemoryCustomerQuery;
use Afree\Partners\Testing\InMemoryPartnerStore;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

/** Comment utiliser les faux fournis par les groupes 2 et 3. */
final class NeighbourContractsTest extends TestCase
{
    public function test_client_archive_lisible_mais_refuse_pour_un_nouveau_document(): void
    {
        $store = new InMemoryPartnerStore;
        $id = $store->addPartner('org-a', 'Papeterie fictive');
        $store->archive('org-a', $id);
        $customers = new InMemoryCustomerQuery($store);

        $this->assertNotNull($customers->findById('org-a', $id));
        $this->expectException(PartnerArchived::class);
        $customers->requireActive('org-a', $id);
    }

    public function test_client_invisible_pour_une_autre_entreprise(): void
    {
        $store = new InMemoryPartnerStore;
        $id = $store->addPartner('org-a', 'Papeterie fictive');

        $this->expectException(PartnerNotFound::class);
        (new InMemoryCustomerQuery($store))->requireActive('org-b', $id);
    }

    public function test_prix_et_taxe_viennent_du_catalogue(): void
    {
        $catalog = new CatalogContractDouble(
            'org-a',
            new ProductSummary('p-1', 'CAH-96', 'Cahier 96 pages', 'stockable', 'u-1', null, false),
            new UnitSummary('u-1', 'U', 'Unité'),
            new TaxRateSummary('t-1', 'Taxe fictive', '10.000'),
            new ApplicablePrice('500.00', 'XAF', '10.000', '550.00', 'standard', null, '50.00'),
            '2026-12-14',
        );
        $price = $catalog->resolve('org-a', 'p-1', '1', new DateTimeImmutable('2026-12-14'));

        $this->assertSame('500.00', $price?->unitPriceExclTax);
        $this->assertSame('10.000', $price?->taxRate);
        $this->assertNull($catalog->findActive('org-b', 'p-1'));
    }
}
