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

/** Écrans Ventes > Devis : droits, boutons, flux complet. */
final class QuoteScreensTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/espace/afree_sales/quotes';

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

    public function test_liste_filtree_par_statut_et_client_sans_fuite_entre_entreprises(): void
    {
        $this->seedQuote($this->org, true);
        $this->seedQuote($this->org, false);
        $this->seedQuote($this->otherOrg, true);
        $this->actAsMemberWith(['sales.quote.read']);

        $this->get(self::BASE)->assertOk()->assertSee('DEV-', false)->assertDontSee('Nouveau devis');
        $this->get(self::BASE.'?status=sent')->assertOk()->assertSee('Envoyé')->assertDontSee('Brouillon</span>', false);
        $this->get(self::BASE.'?customer=Papeterie')->assertOk()->assertSee('Papeterie Moderne');
        $this->get(self::BASE.'?customer=Inconnu')->assertOk()->assertSee('Aucun devis');
        $this->assertSame(1, substr_count($this->get(self::BASE.'?status=sent')->getContent(), 'sq-status sent'));
    }

    public function test_sans_droit_de_lecture_403(): void
    {
        $this->actAsMemberWith(['sales.quote.create']);

        $this->get(self::BASE)->assertForbidden();
    }

    public function test_les_boutons_suivent_les_droits_et_l_etat(): void
    {
        $id = $this->seedQuote($this->org, true);
        $this->actAsMemberWith(['sales.quote.read', 'sales.quote.update']);
        $this->get(self::BASE.'/'.$id)->assertOk()->assertDontSee('Marquer accepté')->assertDontSee('Marquer refusé');

        $this->actAsMemberWith(['sales.quote.read', 'sales.quote.accept', 'sales.quote.reject']);
        $this->get(self::BASE.'/'.$id)->assertOk()->assertSee('Marquer accepté')->assertSee('Marquer refusé');
    }

    public function test_devis_d_une_autre_entreprise_404_sur_les_ecrans(): void
    {
        $foreign = $this->seedQuote($this->otherOrg, true);
        $this->actAsMemberWith(['sales.quote.read', 'sales.quote.accept']);

        $this->get(self::BASE.'/'.$foreign)->assertNotFound();
        $this->get(self::BASE.'/'.$foreign.'/print')->assertNotFound();
        $this->post(self::BASE.'/'.$foreign.'/accept')->assertNotFound();
    }

    public function test_flux_creer_envoyer_accepter(): void
    {
        Event::fake([QuoteAccepted::class]);
        $this->actAsMemberWith(['sales.quote.read', 'sales.quote.create', 'sales.quote.send', 'sales.quote.accept', 'sales.quote.update']);

        $this->post(self::BASE, [
            'customer_id' => $this->customer, 'issued_on' => '2026-12-14', 'valid_until' => '2026-12-31',
            'lines' => [['sku' => 'CAH-100', 'quantity' => '2', 'discount_percent' => '10'], ['sku' => '', 'quantity' => '']],
        ])->assertRedirect();
        $id = (string) DB::table('sales_quotes')->value('id');
        $this->assertSame('draft', DB::table('sales_quotes')->value('status'));
        $this->assertSame(1, DB::table('sales_quote_lines')->count());

        $this->get(self::BASE.'/'.$id.'/edit')->assertOk();
        $this->post(self::BASE.'/'.$id.'/send')->assertRedirect();
        $this->get(self::BASE.'/'.$id.'/edit')->assertRedirect(self::BASE.'/'.$id);
        $this->post(self::BASE.'/'.$id.'/accept')->assertRedirect();

        $this->assertSame('accepted', DB::table('sales_quotes')->value('status'));
        Event::assertDispatchedTimes(QuoteAccepted::class, 1);
        $this->get(self::BASE.'/'.$id.'/print')->assertOk()->assertSee('DEV-', false);
    }

    public function test_reference_inconnue_et_aucune_ligne_sont_refusees(): void
    {
        $this->actAsMemberWith(['sales.quote.create']);
        $base = ['customer_id' => $this->customer, 'issued_on' => '2026-12-14', 'valid_until' => '2026-12-31'];

        $this->post(self::BASE, $base + ['lines' => [['sku' => 'NOPE', 'quantity' => '1']]])->assertSessionHasErrors('quote');
        $this->post(self::BASE, $base + ['lines' => [['sku' => '', 'quantity' => '']]])->assertSessionHasErrors('quote');
        $this->assertSame(0, DB::table('sales_quotes')->count());
    }
}
