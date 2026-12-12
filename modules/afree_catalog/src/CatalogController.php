<?php
declare(strict_types=1);
namespace Afree\Catalog;

use Afree\Catalog\Contracts\Events\{ProductArchived, ProductCreated, ProductPriceChanged, ProductUpdated};
use Afree\Catalog\Contracts\Services\PriceResolver;
use Afree\Catalog\Domain\Decimal;
use DateTimeImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class CatalogController extends CatalogHttp
{
    public function __construct(CatalogAccess $access, private PriceResolver $prices)
    {
        parent::__construct($access);
    }

    private function products(Request $request): Builder
    {
        $columns = ['id','sku','name','description','type','category_id','unit_id','tax_rate_id','barcode',
            'standard_price','currency','archived_at'];
        if ($this->access->allows($request, 'cost.read')) {
            $columns[] = 'purchase_cost';
        }
        return $this->table($request, 'products')->select($columns);
    }

    private function present(object $product): object
    {
        $product->standard_price = Decimal::format((string)$product->standard_price, 2);
        if (isset($product->purchase_cost)) {
            $product->purchase_cost = Decimal::format((string)$product->purchase_cost, 2);
        }
        return $product;
    }

    private function find(Request $request, string $id, bool $active = false): object
    {
        $query = $this->products($request)->where('id', $id);
        if ($active) {
            $query->whereNull('archived_at');
        }
        return $this->present($query->first() ?? abort(404));
    }

    public function index(Request $request)
    {
        $this->require($request, 'product.read');
        $filters = $request->validate([
            'q'=>['nullable','string','max:160'], 'barcode'=>['nullable','string','max:80'],
            'type'=>['nullable',Rule::in(array_keys(self::TYPES))],
            'state'=>['nullable',Rule::in(['active','archived','all'])], 'category'=>['nullable','uuid'],
        ]);
        $query = $this->products($request);
        $section = $request->route('section');
        if ($section === 'products') {
            $query->where('type', '!=', 'service');
        } elseif ($section === 'services') {
            $query->where('type', 'service');
        }
        foreach (['type'=>'type','category'=>'category_id','barcode'=>'barcode'] as $filter=>$column) {
            if (isset($filters[$filter])) {
                $query->where($column, $filters[$filter]);
            }
        }
        if (isset($filters['q'])) {
            CatalogQueries::search($query, $filters['q']);
        }
        match ($filters['state'] ?? 'active') {
            'active'=>$query->whereNull('archived_at'),
            'archived'=>$query->whereNotNull('archived_at'),
            default=>null,
        };
        $items = $query->orderBy('name')->orderBy('id')->paginate(25)->appends($filters)->through($this->present(...));
        if ($this->api($request)) {
            return response()->json($items);
        }
        return $this->page($request, 'index', [
            'items'=>$items, 'section'=>$section, 'filters'=>$filters,
            'categories'=>$this->table($request, 'categories')->orderBy('name')->get(),
        ]);
    }

    private function resolve(Request $request, string $id)
    {
        $data = $request->validate([
            'qty'=>['sometimes','required','string',self::QUANTITY],
            'date'=>['sometimes','required','date_format:Y-m-d'],
            'customer'=>['nullable','string','max:120'],
        ]);
        $quantity = $data['qty'] ?? '1';
        if (Decimal::units($quantity, 3) === 0) {
            throw ValidationException::withMessages(['qty'=>'La quantité doit être strictement positive.']);
        }
        return $this->prices->resolve($this->org($request), $id, $quantity,
            new DateTimeImmutable($data['date'] ?? now()->toDateString()), $data['customer'] ?? null);
    }

    public function price(Request $request, string $id)
    {
        $this->require($request, 'product.read');
        return response()->json($this->resolve($request, $id) ?? abort(404));
    }

    public function show(Request $request, string $id)
    {
        $this->require($request, 'product.read');
        $product = $this->find($request, $id);
        if ($this->api($request)) {
            return response()->json($product);
        }
        return $this->page($request, 'show', $this->references($request) + [
            'product'=>$product, 'price'=>$product->archived_at ? null : $this->resolve($request, $id),
        ]);
    }

    public function form(Request $request, ?string $id = null)
    {
        $this->require($request, 'product.read');
        $this->require($request, $id ? 'product.update' : 'product.create');
        return $this->page($request, 'form', $this->references($request) + [
            'product'=>$id ? $this->find($request, $id, true) : null,
            'defaultType'=>$request->routeIs('catalog.services.create') ? 'service' : 'stockable',
        ]);
    }

    public function save(Request $request, ?string $id = null)
    {
        $this->require($request, 'product.read');
        $this->require($request, $id ? 'product.update' : 'product.create');
        $priceFields = ['standard_price','currency','tax_rate_id','purchase_cost'];
        if (array_intersect($priceFields, array_keys($request->all()))) {
            $this->require($request, 'price.update');
        }
        if ($request->exists('purchase_cost')) {
            $this->require($request, 'cost.read');
        }
        if (is_string($request->input('sku'))) {
            $request->merge(['sku'=>CatalogQueries::sku($request->input('sku'))]);
        }
        $required = $id ? ['sometimes','required'] : ['required'];
        $automaticReference = !$id && !$this->api($request);
        $skuPresence = $automaticReference ? ['nullable'] : $required;
        $fields = $request->validate([
            'organization_id'=>['prohibited'], 'id'=>['prohibited'], 'archived_at'=>['prohibited'],
            'sku'=>[...$skuPresence,'string','max:80',$this->unique($request,'products','sku',$id)],
            'name'=>[...$required,'string','max:160'],
            'type'=>[...$required,Rule::in(array_keys(self::TYPES))],
            'description'=>['nullable','string','max:10000'],
            'category_id'=>['nullable','uuid',$this->exists($request,'categories')],
            'unit_id'=>[...$required,'uuid',$this->exists($request,'units')],
            'barcode'=>['nullable','string','max:80',$this->unique($request,'products','barcode',$id)],
            'tax_rate_id'=>['nullable','uuid',$this->exists($request,'tax_rates')],
            'standard_price'=>['sometimes','required','string',self::MONEY],
            'purchase_cost'=>['nullable','string',self::MONEY],
            'currency'=>['sometimes','required','regex:/^[A-Z]{3}$/D'],
        ]);
        unset($fields['organization_id'], $fields['id'], $fields['archived_at']);
        $org = $this->org($request);
        $key = $id ?? (string)Str::uuid();
        try {
            DB::transaction(function () use ($request, $id, $fields, $org, $key): void {
                if (!$id) {
                    $fields['sku'] ??= $this->nextReference($request, $fields['category_id'] ?? null);
                    $this->insert($request, 'products', $key, $fields + ['standard_price'=>'0.00', 'currency'=>'XAF']);
                    event(new ProductCreated($org, $key));
                    return;
                }
                $query = $this->table($request, 'products')->where('id', $key)->whereNull('archived_at');
                $old = $query->lockForUpdate()->first() ?? abort(404);
                if (isset($fields['currency']) && $fields['currency'] !== $old->currency
                    && $this->table($request, 'price_list_items')->where('product_id', $key)->exists()) {
                    throw ValidationException::withMessages(['currency'=>'La devise est verrouillée quand des règles de prix existent.']);
                }
                $changed = array_filter($fields, static function ($value, string $field) use ($old): bool {
                    if (in_array($field, ['standard_price','purchase_cost'], true) && $value !== null && $old->$field !== null) {
                        return Decimal::format((string)$old->$field, 2) !== Decimal::format($value, 2);
                    }
                    return $old->$field !== $value;
                }, ARRAY_FILTER_USE_BOTH);
                if ($changed) {
                    $query->update($changed + ['updated_at'=>now()]);
                    event(new ProductUpdated($org, $key));
                    if (array_intersect(array_keys($changed), ['standard_price','currency','tax_rate_id'])) {
                        event(new ProductPriceChanged($org, $key));
                    }
                }
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['sku'=>'La référence ou le code-barres est déjà utilisé dans cette entreprise.']);
        }
        return $this->api($request) ? response()->json($this->find($request, $key), $id ? 200 : 201)
            : redirect()->route('catalog.products.show', $key);
    }

    private function nextReference(Request $request, ?string $categoryId): string
    {
        $scope = strtolower($categoryId ?? 'uncategorized');
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::select('select pg_advisory_xact_lock(hashtext(?), hashtext(?))', [$this->org($request), $scope]);
        }

        $prefix = $categoryId ? 'CAT-'.strtoupper(str_replace('-', '', $categoryId)).'-' : 'ART-';
        $highest = 0;
        foreach ($this->table($request, 'products')->where('sku', 'like', $prefix.'%')->pluck('sku') as $sku) {
            $suffix = substr($sku, strlen($prefix));
            if (preg_match('/^\d{1,12}$/D', $suffix)) {
                $highest = max($highest, (int)$suffix);
            }
        }

        return $prefix.str_pad((string)($highest + 1), 4, '0', STR_PAD_LEFT);
    }

    public function archive(Request $request, string $id)
    {
        $this->require($request, 'product.read');
        $this->require($request, 'product.archive');
        DB::transaction(function () use ($request, $id): void {
            $query = $this->table($request, 'products')->where('id', $id);
            $row = $query->lockForUpdate()->first() ?? abort(404);
            if ($row->archived_at === null) {
                $query->update(['archived_at'=>now(), 'updated_at'=>now()]);
                event(new ProductArchived($this->org($request), $id));
            }
        }, 3);
        return $this->api($request) ? response()->noContent() : redirect()->route('catalog.products.show', $id);
    }
}
