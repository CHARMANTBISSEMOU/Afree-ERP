<?php
declare(strict_types=1);
namespace Afree\Catalog\Http\Controllers;

use Afree\Catalog\CatalogHttp;

use Afree\Catalog\Contracts\Events\ProductPriceChanged;
use Afree\Catalog\Domain\Decimal;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class SettingsController extends CatalogHttp
{
    public const RESOURCES = [
        'categories'=>['categories','category.manage','Catégories'],
        'units'=>['units','unit.manage','Unités'],
        'tax-rates'=>['tax_rates','taxrate.manage','Taxes'],
        'price-lists'=>['price_lists','price.update','Listes de prix'],
        'price-rules'=>['price_list_items','price.update','Règles de prix'],
    ];

    public function index(Request $request, ?string $resource = null)
    {
        $this->require($request, 'product.read');
        if ($this->api($request)) {
            [$table] = self::RESOURCES[$resource] ?? abort(404);
            if (in_array($resource, ['price-lists','price-rules'], true)) {
                $this->require($request, 'price.update');
            }
            $rows = $this->table($request, $table)->orderBy('id')->paginate(25)->through(function (object $row) {
                unset($row->organization_id);
                foreach (['rate'=>3,'min_qty'=>3,'unit_price'=>2] as $field=>$scale) {
                    if (isset($row->$field)) {
                        $row->$field = Decimal::format((string)$row->$field, $scale);
                    }
                }
                return $row;
            });
            return response()->json($rows);
        }

        $visible = array_filter(self::RESOURCES, fn(array $item) => $this->access->allows($request, $item[1]));
        abort_if(!$visible, 403);
        $resource = $request->query('resource', array_key_first($visible));
        abort_unless(is_string($resource) && isset($visible[$resource]), 404);
        if (in_array($resource, ['price-lists', 'price-rules'], true)) {
            return app(SpecialPricesController::class)->index($request);
        }
        [$table] = $visible[$resource];
        $edit = $request->query('edit');
        abort_unless($edit === null || (is_string($edit) && Str::isUuid($edit)), 404);
        $record = $edit ? ($this->table($request, $table)->where('id', $edit)->first() ?? abort(404)) : null;

        return $this->page($request, 'settings.index', $this->references($request) + [
            'visible'=>$visible, 'resource'=>$resource, 'record'=>$record,
            'rows'=>$this->table($request, $table)->orderBy('id')->paginate(25)->appends(['resource'=>$resource]),
        ]);
    }

    public function show(Request $request, string $resource, string $id)
    {
        $this->require($request, 'product.read');
        [$table, $permission] = match ($resource) {
            'categories'=>['categories', null],
            'price-lists'=>['price_lists', 'price.update'],
            default=>abort(404),
        };
        if ($permission !== null) {
            $this->require($request, $permission);
        }
        $record = $this->table($request, $table)->where('id', $id)->first() ?? abort(404);
        unset($record->organization_id);
        return response()->json($record);
    }

    private function rules(Request $request, string $resource, string $table, ?string $id): array
    {
        $required = $id ? ['sometimes','required'] : ['required'];
        return match ($resource) {
            'categories'=>[
                'name'=>[...$required,'string','max:120',$this->unique($request,$table,'name',$id)],
                'parent_id'=>['nullable','uuid',$this->exists($request,$table)],
                'reference_prefix'=>['nullable','string','regex:/^[A-Z][A-Z0-9]{1,7}$/D','not_in:ART,CAT',$this->unique($request,$table,'reference_prefix',$id)],
            ],
            'units'=>[
                'name'=>[...$required,'string','max:120'],
                'code'=>[...$required,'string','max:20',$this->unique($request,$table,'code',$id)],
            ],
            'tax-rates'=>[
                'name'=>[...$required,'string','max:120',$this->unique($request,$table,'name',$id)],
                'rate'=>[...$required,'string','regex:/^\d{1,3}(?:\.\d{1,3})?$/D'],
            ],
            'price-lists'=>[
                'name'=>[...$required,'string','max:120',$this->unique($request,$table,'name',$id)],
                'priority'=>[...$required,'integer','between:-2147483648,2147483647'],
            ],
            'price-rules'=>[
                'product_id'=>$id ? ['prohibited'] : ['required','uuid',$this->exists($request,'products')],
                'price_list_id'=>[...$required,'uuid',$this->exists($request,'price_lists')],
                'customer_id'=>['nullable','string','max:120'],
                'min_qty'=>[...$required,'string',self::QUANTITY],
                'starts_on'=>['nullable','date_format:Y-m-d'],
                'ends_on'=>['nullable','date_format:Y-m-d'],
                'unit_price'=>[...$required,'string',self::MONEY],
            ],
        };
    }

    public function save(Request $request, string $resource, ?string $id = null)
    {
        [$table, $permission] = self::RESOURCES[$resource] ?? abort(404);
        if ($resource === 'categories' && is_string($request->input('reference_prefix'))) {
            $prefix = strtoupper(trim($request->input('reference_prefix')));
            $request->merge(['reference_prefix'=>$prefix === '' ? null : $prefix]);
        }
        $this->require($request, 'product.read');
        $this->require($request, $permission);
        $fields = $request->validate($this->rules($request, $resource, $table, $id)
            + ['organization_id'=>['missing'], 'id'=>['missing']]);
        if ($id && $resource === 'price-rules') {
            unset($fields['product_id']);
        }
        $key = $id ?? (string)Str::uuid();
        try {
            DB::transaction(function () use ($request, $resource, $table, $fields, $id, $key): void {
                if ($resource === 'categories' && isset($fields['parent_id'])) {
                    $this->validateParent($request, $key, $fields['parent_id']);
                }
                $query = $this->table($request, $table)->where('id', $key);
                $old = $id ? ($query->lockForUpdate()->first() ?? abort(404)) : null;
                if ($resource === 'price-rules') {
                    $productId = $old->product_id ?? $fields['product_id'];
                    $this->validateRule($request, $productId, $fields + (array)$old);
                }
                if ($id) {
                    $query->update($fields + ['updated_at'=>now()]);
                } else {
                    $this->insert($request, $table, $key, $fields);
                }
                if (isset($productId)) {
                    event(new ProductPriceChanged($this->org($request), $productId));
                } elseif ($old && $resource === 'price-lists' && isset($fields['priority']) && (int)$fields['priority'] !== (int)$old->priority) {
                    foreach ($this->table($request, 'price_list_items')->where('price_list_id', $key)->distinct()->pluck('product_id') as $affected) {
                        event(new ProductPriceChanged($this->org($request), $affected));
                    }
                } elseif ($old && $resource === 'tax-rates' && isset($fields['rate'])
                    && Decimal::format($fields['rate'], 3) !== Decimal::format((string)$old->rate, 3)) {
                    foreach ($this->table($request, 'products')->where('tax_rate_id', $key)->whereNull('archived_at')->pluck('id') as $affected) {
                        event(new ProductPriceChanged($this->org($request), $affected));
                    }
                }
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name'=>'Ce nom ou code est déjà utilisé dans cette entreprise.']);
        }
        return $this->api($request) ? response()->json(['id'=>$key], $id ? 200 : 201)
            : redirect()->route('catalog.settings.index', ['resource'=>$resource]);
    }

    private function validateParent(Request $request, string $key, string $parent): void
    {
        $parents = $this->table($request, 'categories')->orderBy('id')->lockForUpdate()->pluck('parent_id', 'id');
        $seen = [$key=>true];
        while ($parent !== null) {
            if (isset($seen[$parent])) {
                throw ValidationException::withMessages(['parent_id'=>'Cette catégorie créerait un cycle.']);
            }
            $seen[$parent] = true;
            $parent = $parents[$parent] ?? null;
        }
    }

    private function validateRule(Request $request, string $productId, array $fields): void
    {
        abort_unless($this->table($request, 'products')->where('id', $productId)->whereNull('archived_at')->lockForUpdate()->first(), 404);
        if (Decimal::units((string)$fields['min_qty'], 3) === 0) {
            throw ValidationException::withMessages(['min_qty'=>'Le seuil doit être strictement positif.']);
        }
        if (isset($fields['starts_on'], $fields['ends_on']) && $fields['starts_on'] > $fields['ends_on']) {
            throw ValidationException::withMessages(['ends_on'=>'La date de fin précède le début.']);
        }
    }
}
