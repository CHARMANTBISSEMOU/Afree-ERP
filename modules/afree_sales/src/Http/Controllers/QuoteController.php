<?php

declare(strict_types=1);

namespace Afree\Sales\Http\Controllers;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Base\Tenancy\OrganizationContext;
use Afree\Catalog\Contracts\Services\ProductQuery;
use Afree\Partners\Contracts\Dto\PartnerStatus;
use Afree\Partners\Contracts\Services\CustomerQuery;
use Afree\Partners\Contracts\Services\PartnerSearch;
use Afree\Sales\Application\ManageQuotes;
use Afree\Sales\Contracts\Exceptions\SalesException;
use Afree\Sales\Domain\Quote\QuoteStatus;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final readonly class QuoteController
{
    public function __construct(
        private ManageQuotes $quotes,
        private OrganizationContext $context,
        private PartnerSearch $partners,
        private CustomerQuery $customers,
        private ProductQuery $products,
    ) {}

    public function index(Request $request)
    {
        $org = $this->org($request);
        $quotes = DB::table('sales_quotes')->where('organization_id', $org)
            ->orderByDesc('created_at')->orderBy('id')->paginate(20);
        $quotes->getCollection()->transform(function (object $quote): object {
            $quote->effectiveStatus = $this->quotes->status($quote)->value;
            return $quote;
        });

        return view('sales::quotes.index', [
            'quotes' => $quotes, 'canCreate' => $this->permits($request, 'sales.quote.create'),
        ]);
    }

    public function create(Request $request)
    {
        return $this->form($request, null);
    }

    public function searchCustomers(Request $request)
    {
        abort_unless($this->permits($request, 'sales.quote.create') || $this->permits($request, 'sales.quote.update'), 403);
        $term = $request->string('search')->limit(120)->value();

        return response()->json(['data' => array_map(static fn ($customer): array => [
            'id' => $customer->id, 'name' => $customer->name, 'reference' => $customer->reference,
        ], $this->partners->search($this->org($request), $term, 'customer', 60))]);
    }

    public function searchProducts(Request $request)
    {
        $term = $request->string('search')->limit(120)->value();
        $products = $this->products->searchActive($this->org($request), $term, 100);

        return response()->json(['data' => array_map(static fn ($product): array => [
            'id' => $product->id,
            'sku' => $product->sku,
            'name' => $product->name,
            'type' => $product->type,
        ], $products)]);
    }

    public function edit(Request $request, string $quoteId)
    {
        $quote = $this->find($request, $quoteId);
        abort_unless($this->quotes->status($quote) === QuoteStatus::Draft, 409,
            'Seul un devis en brouillon et encore valable peut être modifié.');

        return $this->form($request, $quote);
    }

    public function store(Request $request)
    {
        return $this->save($request);
    }

    public function update(Request $request, string $quoteId)
    {
        return $this->save($request, $quoteId);
    }

    public function show(Request $request, string $quoteId)
    {
        $quote = $this->find($request, $quoteId);
        $status = $this->quotes->status($quote);
        $permissions = [];
        foreach (['update', 'send', 'accept', 'reject'] as $verb) {
            $permissions[$verb] = $this->permits($request, 'sales.quote.'.$verb);
        }
        $canReadOrders = $this->permits($request, 'sales.order.read');
        $linkedOrder = $status === QuoteStatus::Accepted && $canReadOrders
            ? DB::table('sales_orders')->where('organization_id', $this->org($request))
                ->where('quote_id', $quoteId)->first(['id', 'number'])
            : null;
        $canConvert = $linkedOrder === null && $canReadOrders && $this->permits($request, 'sales.order.create');

        return view('sales::quotes.show', [
            'quote' => $quote, 'status' => $status->value, 'lines' => $this->lines($request, $quoteId),
            'permissions' => $permissions, 'canConvert' => $canConvert, 'linkedOrder' => $linkedOrder,
        ]);
    }

    public function send(Request $request, string $quoteId)
    {
        return $this->shift($request, $quoteId, QuoteStatus::Sent,
            'Devis marqué comme envoyé. Aucun e-mail n’a été expédié par Afree-ERP.');
    }

    public function accept(Request $request, string $quoteId)
    {
        return $this->shift($request, $quoteId, QuoteStatus::Accepted, 'Devis accepté.');
    }

    public function reject(Request $request, string $quoteId)
    {
        return $this->shift($request, $quoteId, QuoteStatus::Rejected, 'Devis refusé.');
    }

    private function form(Request $request, ?object $quote)
    {
        $org = $this->org($request);
        $termCustomer = $request->string('client')->limit(120)->value();
        $customers = collect($this->partners->search($org, $termCustomer, 'customer', 60))->keyBy('id');
        $products = collect($this->products->searchActive($org, '', 100))->keyBy('id');
        $prefilledCustomer = null;
        $requestedCustomer = $request->query('customer_id');
        if ($quote === null && is_string($requestedCustomer) && Str::isUuid($requestedCustomer)) {
            $customer = $this->customers->findById($org, $requestedCustomer);
            if ($customer?->status === PartnerStatus::Active) {
                $prefilledCustomer = $customer->id;
                $customers->put($customer->id, $customer);
            }
        }
        $selected = old('customer_id', $quote?->customer_id ?? $prefilledCustomer);
        if (is_string($selected) && Str::isUuid($selected) && ! $customers->has($selected)) {
            $customer = $this->customers->findById($org, $selected);
            if ($customer !== null) {
                $customers->put($customer->id, $customer);
            }
        }
        $savedLines = $quote === null ? [] : $this->lines($request, $quote->id)->map(static fn ($line): array => [
            'product_id' => $line->product_id, 'quantity' => $line->quantity,
            'discount_percent' => self::compactDecimal($line->discount_percent),
            'unit_price' => self::compactDecimal($line->unit_price_snapshot),
        ])->all();
        $oldLines = old('lines', $savedLines);
        $lines = is_array($oldLines) ? array_values(array_slice(array_filter($oldLines, 'is_array'), 0, 40)) : [];
        if ($lines === []) {
            $lines = [['product_id' => '', 'quantity' => '1', 'discount_percent' => '0']];
        }
        foreach ($lines as $line) {
            $id = $line['product_id'] ?? null;
            if (is_string($id) && Str::isUuid($id) && ! $products->has($id)) {
                $product = $this->products->findActive($org, $id);
                if ($product !== null) {
                    $products->put($product->id, $product);
                }
            }
        }

        $user = (int) $request->user()->id;
        $activeModules = app(ModuleLifecycle::class)->activeModuleIds($org);
        $permissions = $this->context->permissionSet($user, $org);
        $canCreateCatalogProduct = Route::has('catalog.products.create')
            && in_array('afree_catalog', $activeModules, true)
            && isset($permissions[ModuleLifecycle::permission('afree_catalog')], $permissions['catalog.product.read'], $permissions['catalog.product.create']);
        $canCreateCustomer = Route::has('partners.customers.create') && Route::has('partners.customers.store')
            && in_array('afree_partners', $activeModules, true)
            && isset($permissions[ModuleLifecycle::permission('afree_partners')], $permissions['partners.customer.create']);

        return view('sales::quotes.form', compact(
            'quote', 'customers', 'products', 'lines', 'termCustomer', 'selected', 'canCreateCatalogProduct', 'canCreateCustomer',
        ));
    }

    private static function compactDecimal(mixed $value): string
    {
        $decimal = (string) $value;

        return str_contains($decimal, '.') ? rtrim(rtrim($decimal, '0'), '.') : $decimal;
    }

    private function save(Request $request, ?string $id = null)
    {
        $data = $request->validate([
            'customer_id' => ['required', 'uuid'],
            'valid_until' => ['required', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'lines' => ['required', 'array', 'min:1', 'max:40'],
            'lines.*' => ['required', 'array:product_id,quantity,discount_percent,unit_price'],
            'lines.*.product_id' => ['required', 'uuid'],
            'lines.*.quantity' => ['required', 'regex:/^\d{1,6}(?:[.,]\d{1,3})?$/D'],
            'lines.*.unit_price' => ['nullable', 'regex:/^\d{1,10}(?:[.,]\d{1,2})?$/D'],
            'lines.*.discount_percent' => ['nullable', 'regex:/^\d{1,3}(?:[.,]\d{1,2})?$/D'],
        ], [
            'customer_id.required' => 'Choisissez un client.',
            'customer_id.uuid' => 'Choisissez un client de la liste.',
            'valid_until.required' => 'Indiquez une date de validité.',
            'valid_until.date_format' => 'La date de validité doit être une date valide.',
            'lines.required' => 'Ajoutez au moins un article.',
            'lines.max' => 'Un devis peut contenir au maximum 40 lignes.',
            'lines.*.product_id.required' => 'Choisissez un article pour chaque ligne.',
            'lines.*.product_id.uuid' => 'Choisissez un article de la liste.',
            'lines.*.quantity.required' => 'Indiquez une quantité.',
            'lines.*.quantity.regex' => 'Indiquez une quantité avec au maximum trois décimales.',
            'lines.*.unit_price.regex' => 'Indiquez un prix unitaire positif ou nul, avec au maximum deux décimales.',
            'lines.*.discount_percent.regex' => 'Indiquez un pourcentage de remise avec au maximum deux décimales.',
        ]);
        try {
            $id = $this->quotes->save($this->org($request), $data, $id);
        } catch (SalesException $e) {
            $this->reportBusinessError($e);
        }

        return redirect()->route('sales.quotes.show', $id)->with('success', 'Brouillon de devis enregistré.');
    }

    private function shift(Request $request, string $id, QuoteStatus $target, string $message)
    {
        try {
            $this->quotes->shift($this->org($request), $id, $target);
        } catch (SalesException $e) {
            $this->reportBusinessError($e);
        }

        return redirect()->route('sales.quotes.show', $id)->with('success', $message);
    }

    private function find(Request $request, string $id): object
    {
        try {
            return $this->quotes->find($this->org($request), $id);
        } catch (SalesException $e) {
            $this->reportBusinessError($e);
        }
    }

    private function reportBusinessError(SalesException $e): never
    {
        abort_if($e->errorCode === 'sales.not_found', 404, $e->getMessage());
        throw ValidationException::withMessages(['devis' => $e->getMessage()]);
    }

    private function lines(Request $request, string $id)
    {
        return DB::table('sales_quote_lines')->where('organization_id', $this->org($request))
            ->where('quote_id', $id)->orderBy('position')->get();
    }

    private function org(Request $request): string
    {
        $org = $request->attributes->get('organization_id');
        abort_unless(is_string($org), 403);
        return $org;
    }

    private function permits(Request $request, string $permission): bool
    {
        return $this->context->permits((int) $request->user()->id, $this->org($request), $permission);
    }
}
