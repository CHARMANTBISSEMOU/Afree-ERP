<?php

declare(strict_types=1);

namespace Afree\Sales\Tests\Unit;

use Afree\Catalog\Contracts\Dto\ApplicablePrice;
use Afree\Catalog\Contracts\Dto\ProductSummary;
use Afree\Partners\Contracts\Dto\CustomerSummary;
use Afree\Partners\Contracts\Dto\PartnerStatus;
use Afree\Partners\Contracts\Exceptions\PartnerArchived;
use Afree\Partners\Contracts\Exceptions\PartnerNotFound;
use Afree\Sales\Application\CustomerSnapshotter;
use Afree\Sales\Application\QuoteLinePricer;
use Afree\Sales\Application\QuoteService;
use Afree\Sales\Contracts\Exceptions\SalesException;
use Afree\Sales\Domain\Quote\QuoteStatus;
use Afree\Sales\Tests\Support\FakeCustomers;
use Afree\Sales\Tests\Support\FakePrices;
use Afree\Sales\Tests\Support\FakeProducts;
use Afree\Sales\Tests\Support\FakeUnits;
use Afree\Sales\Tests\Support\InMemoryQuoteRepository;
use Afree\Sales\Tests\Support\RecordingQuoteEvents;
use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class QuoteServiceTest extends TestCase
{
    private InMemoryQuoteRepository $repo;
    private RecordingQuoteEvents $events;
    private FakeCustomers $customers;
    private QuoteService $service;

    protected function setUp(): void
    {
        $this->repo = new InMemoryQuoteRepository();
        $this->events = new RecordingQuoteEvents();
        $this->customers = new FakeCustomers();
        $products = new FakeProducts();
        $prices = new FakePrices();

        $this->customers->add('org-A', new CustomerSummary('c1', 'CLI-2026-0001', 'Papeterie Moderne', null, null, null, PartnerStatus::Active, null, 30));
        $this->customers->add('org-A', new CustomerSummary('c9', 'CLI-2026-0009', 'Ancien client', null, null, null, PartnerStatus::Archived));
        $products->add('org-A', new ProductSummary('p1', 'CAH-100', 'Cahier 100 pages', 'stockable', 'u-piece', null, false));
        $products->add('org-A', new ProductSummary('p2', 'STY-01', 'Stylo bleu', 'stockable', 'u-piece', null, false));
        $prices->items['org-A/p1'] = new ApplicablePrice('1500', 'XAF', '19.25', '1788.75', 'base', null);
        $prices->items['org-A/p2'] = new ApplicablePrice('200', 'XAF', '19.25', '238.50', 'base', null);

        $this->service = new QuoteService(
            $this->repo,
            new CustomerSnapshotter($this->customers),
            new QuoteLinePricer($products, $prices, new FakeUnits()),
            $this->events,
        );
    }

    private function d(string $date): DateTimeImmutable
    {
        return new DateTimeImmutable($date);
    }

    /** @return array{string, string, string} */
    private function createSent(): array
    {
        $q = $this->service->create('org-A', 'c1', $this->d('2026-12-14'), $this->d('2026-12-31'), [
            ['product_id' => 'p1', 'quantity' => '5', 'discount_percent' => '10'],
        ]);
        $this->service->send('org-A', $q->id, $this->d('2026-12-15'));

        return ['org-A', $q->id, 'corr-1'];
    }

    public function test_creation_copie_le_client_et_calcule_les_totaux(): void
    {
        $q = $this->service->create('org-A', 'c1', $this->d('2026-12-14'), $this->d('2026-12-31'), [
            ['product_id' => 'p1', 'quantity' => '5', 'discount_percent' => '10'],
            ['product_id' => 'p2', 'quantity' => '10'],
        ], 'Livraison sous 48 h');

        $this->assertSame('DEV-2026-0001', $q->number);
        $this->assertSame(QuoteStatus::Draft, $q->status());
        $this->assertSame('Papeterie Moderne', $q->customer->name);
        $this->assertSame('XAF', $q->currency);
        $this->assertSame(2, count($q->lines()));
        // ligne 1 : HT 6750, taxe 1299 ; ligne 2 : 10 x 200 = 2000, taxe 385
        $this->assertSame(8750, $q->totals()->subtotalMinor);
        $this->assertSame(1299 + 385, $q->totals()->taxMinor);
        $this->assertSame(8750 + 1299 + 385, $q->totals()->totalMinor);
    }

    public function test_numeros_successifs(): void
    {
        $a = $this->service->create('org-A', 'c1', $this->d('2026-12-14'), $this->d('2026-12-31'), [['product_id' => 'p1', 'quantity' => '1']]);
        $b = $this->service->create('org-A', 'c1', $this->d('2026-12-14'), $this->d('2026-12-31'), [['product_id' => 'p1', 'quantity' => '1']]);

        $this->assertSame('DEV-2026-0001', $a->number);
        $this->assertSame('DEV-2026-0002', $b->number);
    }

    public function test_client_archive_ou_autre_entreprise_refuse(): void
    {
        $lines = [['product_id' => 'p1', 'quantity' => '1']];
        try {
            $this->service->create('org-A', 'c9', $this->d('2026-12-14'), $this->d('2026-12-31'), $lines);
            $this->fail('Client archivé accepté');
        } catch (PartnerArchived) {
            $this->addToAssertionCount(1);
        }
        $this->expectException(PartnerNotFound::class);
        $this->service->create('org-B', 'c1', $this->d('2026-12-14'), $this->d('2026-12-31'), $lines);
    }

    public function test_devis_sans_ligne_refuse(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->service->create('org-A', 'c1', $this->d('2026-12-14'), $this->d('2026-12-31'), []);
    }

    public function test_validite_avant_emission_refusee(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->service->create('org-A', 'c1', $this->d('2026-12-14'), $this->d('2026-12-01'), [['product_id' => 'p1', 'quantity' => '1']]);
    }

    public function test_modification_du_brouillon(): void
    {
        $q = $this->service->create('org-A', 'c1', $this->d('2026-12-14'), $this->d('2026-12-31'), [['product_id' => 'p1', 'quantity' => '5']]);

        $u = $this->service->updateDraft('org-A', $q->id, $this->d('2026-12-14'), $this->d('2027-01-15'), [['product_id' => 'p2', 'quantity' => '10']], 'Nouvelle version');

        $this->assertSame(2000, $u->totals()->subtotalMinor);
        $this->assertSame('2027-01-15', $u->validUntil()->format('Y-m-d'));
        $this->assertSame('Nouvelle version', $u->notes());
    }

    public function test_modification_impossible_apres_envoi(): void
    {
        [$org, $id] = $this->createSent();

        try {
            $this->service->updateDraft($org, $id, $this->d('2026-12-14'), $this->d('2026-12-31'), [['product_id' => 'p1', 'quantity' => '1']]);
            $this->fail('Un devis envoyé a été modifié');
        } catch (SalesException $e) {
            $this->assertSame('sales.conflict', $e->errorCode);
        }
    }

    public function test_acceptation_emet_un_seul_evenement(): void
    {
        [$org, $id, $corr] = $this->createSent();

        $q = $this->service->accept($org, $id, $corr, $this->d('2026-12-20'));

        $this->assertSame(QuoteStatus::Accepted, $q->status());
        $this->assertSame([['org-A', 'corr-1', $id, 'c1']], $this->events->accepted);

        try {
            $this->service->accept($org, $id, $corr, $this->d('2026-12-21'));
            $this->fail('Double acceptation');
        } catch (SalesException $e) {
            $this->assertSame('sales.conflict', $e->errorCode);
        }
        $this->assertSame(1, count($this->events->accepted));
    }

    public function test_refus_sans_evenement_d_acceptation(): void
    {
        [$org, $id] = $this->createSent();

        $q = $this->service->refuse($org, $id, $this->d('2026-12-20'));

        $this->assertSame(QuoteStatus::Refused, $q->status());
        $this->assertSame([], $this->events->accepted);
    }

    public function test_brouillon_non_acceptable(): void
    {
        $q = $this->service->create('org-A', 'c1', $this->d('2026-12-14'), $this->d('2026-12-31'), [['product_id' => 'p1', 'quantity' => '1']]);

        try {
            $this->service->accept('org-A', $q->id, 'corr', $this->d('2026-12-15'));
            $this->fail('Un brouillon a été accepté');
        } catch (SalesException $e) {
            $this->assertSame('sales.conflict', $e->errorCode);
        }
        $this->assertSame([], $this->events->accepted);
    }

    public function test_devis_perime_non_acceptable_et_non_envoyable(): void
    {
        [$org, $id] = $this->createSent();

        try {
            $this->service->accept($org, $id, 'corr', $this->d('2027-01-01'));
            $this->fail('Un devis périmé a été accepté');
        } catch (SalesException $e) {
            $this->assertSame('sales.conflict', $e->errorCode);
        }

        $draft = $this->service->create('org-A', 'c1', $this->d('2026-12-14'), $this->d('2026-12-20'), [['product_id' => 'p1', 'quantity' => '1']]);
        $this->expectException(SalesException::class);
        $this->service->send('org-A', $draft->id, $this->d('2026-12-21'));
    }

    public function test_jour_de_validite_inclus(): void
    {
        [$org, $id, $corr] = $this->createSent();

        $q = $this->service->accept($org, $id, $corr, $this->d('2026-12-31 18:00'));

        $this->assertSame(QuoteStatus::Accepted, $q->status());
    }

    public function test_autre_entreprise_voit_un_devis_introuvable(): void
    {
        [, $id] = $this->createSent();

        foreach (['get', 'accept', 'refuse', 'send'] as $action) {
            try {
                match ($action) {
                    'get' => $this->service->get('org-B', $id),
                    'accept' => $this->service->accept('org-B', $id, 'c', $this->d('2026-12-20')),
                    'refuse' => $this->service->refuse('org-B', $id, $this->d('2026-12-20')),
                    'send' => $this->service->send('org-B', $id, $this->d('2026-12-20')),
                };
                $this->fail("Fuite entre entreprises via $action");
            } catch (SalesException $e) {
                $this->assertSame('sales.not_found', $e->errorCode);
            }
        }
        $this->assertSame([], $this->events->accepted);
    }

    public function test_article_sans_prix_bloque_la_creation(): void
    {
        $this->expectException(\Afree\Sales\Domain\Quote\QuoteLineException::class);
        $this->service->create('org-A', 'c1', $this->d('2026-12-14'), $this->d('2026-12-31'), [['product_id' => 'inconnu', 'quantity' => '1']]);
    }
}
