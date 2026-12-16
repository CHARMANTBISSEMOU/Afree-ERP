<?php

declare(strict_types=1);

namespace Afree\Sales\Tests\Feature;

use Afree\Catalog\Contracts\Dto\ApplicablePrice;
use Afree\Catalog\Contracts\Dto\ProductSummary;
use Afree\Partners\Contracts\Dto\AddressSummary;
use Afree\Partners\Contracts\Dto\CustomerSummary;
use Afree\Partners\Contracts\Dto\PartnerStatus;
use Afree\Sales\Application\CustomerSnapshotter;
use Afree\Sales\Application\QuoteLinePricer;
use Afree\Sales\Application\QuoteService;
use Afree\Sales\Contracts\Dto\QuoteStatus as PublicStatus;
use Afree\Sales\Contracts\Events\QuoteAccepted;
use Afree\Sales\Contracts\Exceptions\SalesException;
use Afree\Sales\Domain\Quote\QuoteStatus;
use Afree\Sales\Infrastructure\Events\LaravelQuoteEvents;
use Afree\Sales\Infrastructure\Repositories\DatabaseQuoteQuery;
use Afree\Sales\Infrastructure\Repositories\DatabaseQuoteRepository;
use Afree\Sales\Tests\Support\FakeCustomers;
use Afree\Sales\Tests\Support\FakePrices;
use Afree\Sales\Tests\Support\FakeProducts;
use Afree\Sales\Tests\Support\FakeUnits;
use DateTimeImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Persistance réelle des devis (base de test), avec les contrats voisins simulés. */
final class QuotePersistenceTest extends TestCase
{
    use RefreshDatabase;

    private const ORG_A = '11111111-1111-4111-8111-111111111111';
    private const CUST = '33333333-3333-4333-8333-333333333333';
    private const PROD1 = '44444444-4444-4444-8444-444444444441';
    private const PROD2 = '44444444-4444-4444-8444-444444444442';
    private const ORG_B = '22222222-2222-4222-8222-222222222222';

    private DatabaseQuoteRepository $repo;
    private QuoteService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $customers = new FakeCustomers();
        $products = new FakeProducts();
        $prices = new FakePrices();

        $customers->add(self::ORG_A, new CustomerSummary(self::CUST, 'CLI-2026-0001', 'Papeterie Moderne', 'M012345678901A', null, null, PartnerStatus::Active, null, 30,
            new AddressSummary('12 rue de la Paix', null, 'Douala', 'Littoral', null, 'CM')));
        $products->add(self::ORG_A, new ProductSummary(self::PROD1, 'CAH-100', 'Cahier 100 pages', 'stockable', 'u-piece', null, false));
        $products->add(self::ORG_A, new ProductSummary(self::PROD2, 'STY-01', 'Stylo bleu', 'stockable', 'u-piece', null, false));
        $prices->items[self::ORG_A.'/'.self::PROD1] = new ApplicablePrice('1500', 'XAF', '19.25', '1788.75', 'base', null);
        $prices->items[self::ORG_A.'/'.self::PROD2] = new ApplicablePrice('200', 'XAF', '19.25', '238.50', 'base', null);

        $this->repo = new DatabaseQuoteRepository();
        $this->service = new QuoteService(
            $this->repo,
            new CustomerSnapshotter($customers),
            new QuoteLinePricer($products, $prices, new FakeUnits()),
            new LaravelQuoteEvents(),
        );
    }

    private function d(string $date): DateTimeImmutable
    {
        return new DateTimeImmutable($date);
    }

    /** @return string identifiant du devis créé */
    private function createQuote(): string
    {
        return $this->service->create(self::ORG_A, self::CUST, $this->d('2026-12-14'), $this->d('2026-12-31'), [
            ['product_id' => self::PROD1, 'quantity' => '5', 'discount_percent' => '10'],
            ['product_id' => self::PROD2, 'quantity' => '10'],
        ], 'Livraison sous 48 h')->id;
    }

    public function test_creation_puis_relecture_identiques(): void
    {
        $id = $this->createQuote();

        $q = $this->repo->find(self::ORG_A, $id);

        $this->assertNotNull($q);
        $this->assertSame('DEV-2026-0001', $q->number);
        $this->assertSame(QuoteStatus::Draft, $q->status());
        $this->assertSame('Papeterie Moderne', $q->customer->name);
        $this->assertSame('Douala', $q->customer->billingAddress['city']);
        $this->assertSame(30, $q->customer->paymentTermDays);
        $this->assertSame(2, count($q->lines()));
        $this->assertSame(8750, $q->totals()->subtotalMinor);
        $this->assertSame(1299 + 385, $q->totals()->taxMinor);
        $this->assertSame('Livraison sous 48 h', $q->notes());
        $this->assertSame(1, DB::table('sales_quotes')->count());
        $this->assertSame(2, DB::table('sales_quote_lines')->count());
    }

    public function test_les_montants_sont_stockes_en_decimaux_exacts(): void
    {
        $this->createQuote();

        $row = DB::table('sales_quotes')->first();
        $this->assertSame(8750.0, (float) $row->subtotal);
        $this->assertSame(10434.0, (float) $row->total);
        $line = DB::table('sales_quote_lines')->orderBy('position')->first();
        $this->assertSame(1500.0, (float) $line->unit_price_snapshot);
        $this->assertSame('CAH-100', $line->sku_snapshot);
    }

    public function test_un_devis_d_une_autre_entreprise_est_introuvable(): void
    {
        $id = $this->createQuote();

        $this->assertNull($this->repo->find(self::ORG_B, $id));
        $this->expectException(SalesException::class);
        $this->service->get(self::ORG_B, $id);
    }

    public function test_modification_remplace_les_lignes(): void
    {
        $id = $this->createQuote();

        $this->service->updateDraft(self::ORG_A, $id, $this->d('2026-12-14'), $this->d('2027-01-15'), [['product_id' => self::PROD2, 'quantity' => '3']]);

        $q = $this->repo->find(self::ORG_A, $id);
        $this->assertSame(1, count($q->lines()));
        $this->assertSame(600, $q->totals()->subtotalMinor);
        $this->assertSame('2027-01-15', $q->validUntil()->format('Y-m-d'));
        $this->assertSame(1, DB::table('sales_quote_lines')->count());
    }

    public function test_numeros_par_entreprise_et_par_annee(): void
    {
        $this->createQuote();
        $this->createQuote();

        $this->assertSame('DEV-2026-0003', $this->repo->nextNumber(self::ORG_A, 2026));
        $this->assertSame('DEV-2026-0001', $this->repo->nextNumber(self::ORG_B, 2026));
        $this->assertSame('DEV-2027-0001', $this->repo->nextNumber(self::ORG_A, 2027));
    }

    public function test_acceptation_enregistre_le_statut_et_emet_l_evenement(): void
    {
        Event::fake([QuoteAccepted::class]);
        $id = $this->createQuote();
        $this->service->send(self::ORG_A, $id, $this->d('2026-12-15'));

        $this->service->accept(self::ORG_A, $id, 'corr-42', $this->d('2026-12-20 10:00:00'));

        $this->assertSame('accepted', DB::table('sales_quotes')->value('status'));
        $this->assertNotNull(DB::table('sales_quotes')->value('accepted_at'));
        Event::assertDispatched(QuoteAccepted::class, fn (QuoteAccepted $e) => $e->quoteId === $id && $e->customerId === self::CUST && $e->organizationId === self::ORG_A && $e->correlationId === 'corr-42');
        Event::assertDispatchedTimes(QuoteAccepted::class, 1);
    }

    public function test_refus_enregistre_le_statut_sans_evenement(): void
    {
        Event::fake([QuoteAccepted::class]);
        $id = $this->createQuote();
        $this->service->send(self::ORG_A, $id, $this->d('2026-12-15'));

        $this->service->refuse(self::ORG_A, $id, $this->d('2026-12-20'));

        $this->assertSame('refused', DB::table('sales_quotes')->value('status'));
        Event::assertNotDispatched(QuoteAccepted::class);
    }

    public function test_contrat_public_quote_query(): void
    {
        $id = $this->createQuote();
        $query = new DatabaseQuoteQuery($this->repo);

        $data = $query->find(self::ORG_A, $id);

        $this->assertSame($id, $data->id);
        $this->assertSame('DEV-2026-0001', $data->number);
        $this->assertSame(self::CUST, $data->customerId);
        $this->assertSame(PublicStatus::Draft, $data->status);
        $this->assertSame('2026-12-31', $data->validUntil);
        $this->assertSame('XAF', $data->currency);
        $this->assertSame('8750.0000', $data->totalExclTax);
        $this->assertSame('1684.0000', $data->totalTax);
        $this->assertSame('10434.0000', $data->totalInclTax);
        $this->assertSame(2, count($data->lines));
        $this->assertSame('CAH-100', $data->lines[0]->sku);
        $this->assertSame('6750.0000', $data->lines[0]->totalExclTax);
    }

    public function test_quote_query_refuse_une_autre_entreprise(): void
    {
        $id = $this->createQuote();

        try {
            (new DatabaseQuoteQuery($this->repo))->find(self::ORG_B, $id);
            $this->fail('Fuite entre entreprises');
        } catch (SalesException $e) {
            $this->assertSame('sales.not_found', $e->errorCode);
        }
    }

    public function test_une_ligne_ne_peut_pas_pointer_vers_le_devis_d_une_autre_entreprise(): void
    {
        $id = $this->createQuote();

        $this->expectException(QueryException::class);
        DB::table('sales_quote_lines')->insert([
            'id' => (string) Str::uuid7(), 'organization_id' => self::ORG_B, 'quote_id' => $id, 'position' => 9,
            'product_id' => self::PROD1, 'sku_snapshot' => 'X', 'label_snapshot' => 'X', 'type_snapshot' => 'stockable', 'unit_snapshot' => 'PCE',
            'unit_price_snapshot' => 1, 'tax_rate_snapshot' => 0, 'quantity' => 1, 'discount_percent' => 0,
            'line_subtotal' => 1, 'line_tax' => 0, 'line_total' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
