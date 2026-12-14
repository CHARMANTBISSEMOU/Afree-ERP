<?php

declare(strict_types=1);

namespace Afree\Sales\Tests\Feature;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Catalog\Contracts\Dto\ApplicablePrice;
use Afree\Catalog\Contracts\Dto\ProductSummary;
use Afree\Catalog\Contracts\Services\ProductQuery;
use Afree\Catalog\Contracts\Services\PriceResolver;
use Afree\Catalog\Contracts\Services\UnitQuery;
use Afree\Partners\Contracts\Dto\AddressSummary;
use Afree\Partners\Contracts\Dto\CustomerSummary;
use Afree\Partners\Contracts\Dto\PartnerStatus;
use Afree\Partners\Contracts\Services\CustomerQuery;
use Afree\Sales\Application\Ports\QuoteEvents;
use Afree\Sales\Application\Ports\QuoteRepository;
use Afree\Sales\Application\QuoteService;
use Afree\Sales\Contracts\Events\QuoteAccepted;
use Afree\Sales\Infrastructure\Events\LaravelQuoteEvents;
use Afree\Sales\Infrastructure\Repositories\DatabaseQuoteRepository;
use Afree\Sales\Tests\Support\FakeCustomers;
use Afree\Sales\Tests\Support\FakePrices;
use Afree\Sales\Tests\Support\FakeProducts;
use Afree\Sales\Tests\Support\FakeUnits;
use App\Models\User;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\TestCase;

/** API /api/v1/sales/quotes : droits (403), isolation (404), états (409), succès. */
final class QuoteApiTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/api/v1/sales/quotes';

    private string $org;
    private string $otherOrg;
    private string $customer;
    private string $product;
    private string $otherCustomer;
    private string $otherProduct;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('t', 32))]);
        $this->org = $this->organization();
        $this->otherOrg = $this->organization();
        $this->customer = (string) Str::uuid();
        $this->product = (string) Str::uuid();
        $this->otherCustomer = (string) Str::uuid();
        $this->otherProduct = (string) Str::uuid();

        $customers = new FakeCustomers();
        $products = new FakeProducts();
        $prices = new FakePrices();
        foreach ([[$this->org, $this->customer, $this->product], [$this->otherOrg, $this->otherCustomer, $this->otherProduct]] as [$o, $c, $p]) {
            $customers->add($o, new CustomerSummary($c, 'CLI-0001', 'Papeterie Moderne', null, null, null, PartnerStatus::Active, null, 30,
                new AddressSummary('12 rue de la Paix', null, 'Douala', 'Littoral', null, 'CM')));
            $products->add($o, new ProductSummary($p, 'CAH-100', 'Cahier 100 pages', 'stockable', 'u-piece', null, false));
            $prices->items[$o.'/'.$p] = new ApplicablePrice('1500', 'XAF', '19.25', '1788.75', 'base', null);
        }
        $this->app->instance(CustomerQuery::class, $customers);
        $this->app->instance(ProductQuery::class, $products);
        $this->app->instance(PriceResolver::class, $prices);
        $this->app->instance(UnitQuery::class, new FakeUnits());
        $this->app->bind(QuoteRepository::class, DatabaseQuoteRepository::class);
        $this->app->bind(QuoteEvents::class, LaravelQuoteEvents::class);
    }

    private function organization(): string
    {
        $id = (string) Str::uuid();
        DB::table('base_organizations')->insert(['id' => $id, 'key' => $id]);
        DB::table('base_module_installations')->insert([
            'organization_id' => $id, 'module_id' => 'afree_sales', 'state' => 'active',
            'manifest' => '{}', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }

    /** @param list<string> $permissions */
    private function actAsMemberWith(array $permissions): void
    {
        $user = User::factory()->create();
        $membership = DB::table('base_memberships')->insertGetId(['organization_id' => $this->org, 'user_id' => $user->id]);
        $role = DB::table('base_roles')->insertGetId(['code' => 'sales_test_'.Str::lower(Str::random(10))]);
        DB::table('base_membership_roles')->insert(['membership_id' => $membership, 'role_id' => $role]);
        foreach ([ModuleLifecycle::permission('afree_sales'), ...$permissions] as $code) {
            DB::table('base_permissions')->insertOrIgnore(['code' => $code]);
            $pid = DB::table('base_permissions')->where('code', $code)->value('id');
            DB::table('base_role_permissions')->insertOrIgnore(['role_id' => $role, 'permission_id' => $pid]);
        }
        $this->actingAs($user)->withSession(['organization_id' => $this->org]);
    }

    private function seedQuote(string $org, bool $sent): string
    {
        $service = $this->app->make(QuoteService::class);
        $own = $org === $this->org;
        $quote = $service->create($org, $own ? $this->customer : $this->otherCustomer, new DateTimeImmutable('today'), new DateTimeImmutable('+30 days'), [
            ['product_id' => $own ? $this->product : $this->otherProduct, 'quantity' => '2'],
        ]);
        if ($sent) {
            $service->send($org, $quote->id, new DateTimeImmutable());
        }

        return $quote->id;
    }

    public function test_accepter_sans_le_droit_accept_donne_403_meme_avec_update(): void
    {
        $id = $this->seedQuote($this->org, true);
        $this->actAsMemberWith(['sales.quote.read', 'sales.quote.update']);

        $this->postJson(self::BASE.'/'.$id.'/accept')->assertForbidden();
        $this->postJson(self::BASE.'/'.$id.'/reject')->assertForbidden();
        $this->assertSame('sent', DB::table('sales_quotes')->value('status'));
    }

    public function test_devis_d_une_autre_entreprise_donne_404(): void
    {
        $foreign = $this->seedQuote($this->otherOrg, true);
        $this->actAsMemberWith(['sales.quote.read', 'sales.quote.accept', 'sales.quote.reject']);

        $this->getJson(self::BASE.'/'.$foreign)->assertNotFound();
        $this->postJson(self::BASE.'/'.$foreign.'/accept')->assertNotFound();
        $this->postJson(self::BASE.'/'.$foreign.'/reject')->assertNotFound();
        $this->postJson(self::BASE.'/'.Str::uuid().'/accept')->assertNotFound();
        $this->assertSame('sent', DB::table('sales_quotes')->where('organization_id', $this->otherOrg)->value('status'));
    }

    public function test_accepter_ou_refuser_un_brouillon_donne_409(): void
    {
        $id = $this->seedQuote($this->org, false);
        $this->actAsMemberWith(['sales.quote.accept', 'sales.quote.reject']);

        $this->postJson(self::BASE.'/'.$id.'/accept')->assertStatus(409)->assertJsonPath('error', 'sales.conflict');
        $this->postJson(self::BASE.'/'.$id.'/reject')->assertStatus(409);
        $this->assertSame('draft', DB::table('sales_quotes')->value('status'));
    }

    public function test_acceptation_reussie_publie_l_evenement_une_seule_fois(): void
    {
        Event::fake([QuoteAccepted::class]);
        $id = $this->seedQuote($this->org, true);
        $this->actAsMemberWith(['sales.quote.accept']);

        $this->postJson(self::BASE.'/'.$id.'/accept')->assertOk()
            ->assertJsonPath('data.status', 'accepted')
            ->assertJsonPath('data.id', $id);
        Event::assertDispatchedTimes(QuoteAccepted::class, 1);

        $this->postJson(self::BASE.'/'.$id.'/accept')->assertStatus(409);
        Event::assertDispatchedTimes(QuoteAccepted::class, 1);
    }

    public function test_refus_reussi_sans_evenement_puis_409_si_on_accepte(): void
    {
        Event::fake([QuoteAccepted::class]);
        $id = $this->seedQuote($this->org, true);
        $this->actAsMemberWith(['sales.quote.accept', 'sales.quote.reject']);

        $this->postJson(self::BASE.'/'.$id.'/reject')->assertOk()->assertJsonPath('data.status', 'refused');
        $this->postJson(self::BASE.'/'.$id.'/accept')->assertStatus(409);
        Event::assertNotDispatched(QuoteAccepted::class);
    }

    public function test_creation_lecture_et_liste(): void
    {
        $this->actAsMemberWith(['sales.quote.read', 'sales.quote.create']);

        $created = $this->postJson(self::BASE, [
            'customer_id' => $this->customer,
            'issued_on' => '2026-12-14',
            'valid_until' => '2026-12-31',
            'lines' => [['product_id' => $this->product, 'quantity' => '2', 'discount_percent' => '10']],
        ])->assertCreated()
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.total_excl_tax', '2700.0000');
        $id = $created->json('data.id');

        $this->getJson(self::BASE.'/'.$id)->assertOk()->assertJsonCount(1, 'data.lines');
        $this->getJson(self::BASE.'?status=draft')->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson(self::BASE.'?status=sent')->assertOk()->assertJsonPath('meta.total', 0);
    }

    public function test_creation_invalide_donne_422_et_sans_droit_403(): void
    {
        $this->actAsMemberWith(['sales.quote.read']);
        $this->postJson(self::BASE, [])->assertForbidden();

        $this->actAsMemberWith(['sales.quote.create']);
        $this->postJson(self::BASE, ['customer_id' => $this->customer, 'issued_on' => '2026-12-14', 'valid_until' => '2026-12-01', 'lines' => []])
            ->assertUnprocessable();
    }
}
