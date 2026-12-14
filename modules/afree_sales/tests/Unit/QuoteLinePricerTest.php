<?php

declare(strict_types=1);

namespace Afree\Sales\Tests\Unit;

use Afree\Catalog\Contracts\Dto\ApplicablePrice;
use Afree\Catalog\Contracts\Dto\ProductSummary;
use Afree\Catalog\Contracts\Dto\UnitSummary;
use Afree\Catalog\Contracts\Services\PriceResolver;
use Afree\Catalog\Contracts\Services\ProductQuery;
use Afree\Catalog\Contracts\Services\UnitQuery;
use Afree\Sales\Application\QuoteLinePricer;
use Afree\Sales\Domain\Quote\QuoteLineException;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

/** Doubles locaux : respectent les règles des contrats du catalogue (organisation, article actif). */
final class FakeProducts implements ProductQuery
{
    /** @var array<string, ProductSummary> */
    public array $items = [];

    public function add(string $org, ProductSummary $p): void
    {
        $this->items[$org.'/'.$p->id] = $p;
    }

    public function findActive(string $organizationId, string $productId): ?ProductSummary
    {
        $p = $this->items[$organizationId.'/'.$productId] ?? null;

        return $p !== null && ! $p->archived ? $p : null;
    }

    public function findHistorical(string $organizationId, string $productId): ?ProductSummary
    {
        return $this->items[$organizationId.'/'.$productId] ?? null;
    }

    public function findActiveBySku(string $organizationId, string $sku): ?ProductSummary
    {
        return null;
    }

    public function searchActive(string $organizationId, string $search, int $limit = 20): array
    {
        return [];
    }
}

final class FakePrices implements PriceResolver
{
    /** @var array<string, ApplicablePrice> */
    public array $items = [];

    public function resolve(string $organizationId, string $productId, string $quantity, DateTimeImmutable $date, ?string $customerId = null): ?ApplicablePrice
    {
        return $this->items[$organizationId.'/'.$productId] ?? null;
    }
}

final class FakeUnits implements UnitQuery
{
    public function findUnit(string $organizationId, string $unitId): ?UnitSummary
    {
        return $unitId === 'u-piece' ? new UnitSummary('u-piece', 'PCE', 'Pièce') : null;
    }
}

final class QuoteLinePricerTest extends TestCase
{
    private FakeProducts $products;
    private FakePrices $prices;
    private QuoteLinePricer $pricer;

    protected function setUp(): void
    {
        $this->products = new FakeProducts();
        $this->prices = new FakePrices();
        $this->pricer = new QuoteLinePricer($this->products, $this->prices, new FakeUnits());
        $this->products->add('org-A', new ProductSummary('p1', 'CAH-100', 'Cahier 100 pages', 'stockable', 'u-piece', null, false));
        $this->prices->items['org-A/p1'] = new ApplicablePrice('1500.00', 'XAF', '19.25', '1788.75', 'base', null);
    }

    private function day(): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-12-14');
    }

    public function test_ligne_xaf_en_francs_entiers(): void
    {
        $l = $this->pricer->price('org-A', 'p1', '5', '10', $this->day());

        $this->assertSame('CAH-100', $l->sku);
        $this->assertSame('PCE', $l->unit);
        $this->assertSame('XAF', $l->currency);
        $this->assertSame(1500, $l->unitPriceMinor);
        // 5 x 1500 = 7500 ; remise 10 % = 750 ; HT 6750 ; taxe 19,25 % = 1299 ; TTC 8049
        $this->assertSame(6750, $l->totals->netMinor);
        $this->assertSame(1299, $l->totals->taxMinor);
        $this->assertSame(8049, $l->totals->totalMinor);
    }

    public function test_devise_a_deux_decimales(): void
    {
        $this->prices->items['org-A/p1'] = new ApplicablePrice('12.50', 'EUR', '20', '15.00', 'base', null);

        $l = $this->pricer->price('org-A', 'p1', '2', '0', $this->day());

        $this->assertSame(1250, $l->unitPriceMinor);
        $this->assertSame(2500, $l->totals->netMinor);
        $this->assertSame(500, $l->totals->taxMinor);
    }

    public function test_article_inconnu_ou_autre_entreprise(): void
    {
        $this->expectException(QuoteLineException::class);
        $this->pricer->price('org-B', 'p1', '1', '0', $this->day());
    }

    public function test_article_archive_refuse(): void
    {
        $this->products->add('org-A', new ProductSummary('p2', 'OLD', 'Ancien', 'stockable', 'u-piece', null, true));

        try {
            $this->pricer->price('org-A', 'p2', '1', '0', $this->day());
            $this->fail('Un article archivé doit être refusé');
        } catch (QuoteLineException $e) {
            $this->assertSame(QuoteLineException::PRODUCT_UNAVAILABLE, $e->errorCode);
        }
    }

    public function test_sans_prix_applicable(): void
    {
        $this->products->add('org-A', new ProductSummary('p3', 'NOPRICE', 'Sans prix', 'service', 'u-piece', null, false));

        try {
            $this->pricer->price('org-A', 'p3', '1', '0', $this->day());
            $this->fail('Une ligne sans prix doit être refusée');
        } catch (QuoteLineException $e) {
            $this->assertSame(QuoteLineException::NO_PRICE, $e->errorCode);
        }
    }

    public function test_devise_differente_du_devis(): void
    {
        try {
            $this->pricer->price('org-A', 'p1', '1', '0', $this->day(), null, 'EUR');
            $this->fail('Deux devises dans un devis doivent être refusées');
        } catch (QuoteLineException $e) {
            $this->assertSame(QuoteLineException::CURRENCY_MISMATCH, $e->errorCode);
        }
    }

    public function test_unite_inconnue_garde_son_identifiant(): void
    {
        $this->products->add('org-A', new ProductSummary('p4', 'KG-1', 'Sucre', 'stockable', 'u-autre', null, false));
        $this->prices->items['org-A/p4'] = new ApplicablePrice('800', 'XAF', '0', '800', 'base', null);

        $l = $this->pricer->price('org-A', 'p4', '2.5', '0', $this->day());

        $this->assertSame('u-autre', $l->unit);
        $this->assertSame(2000, $l->totals->netMinor);
    }
}
