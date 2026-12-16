<?php
declare(strict_types=1);
namespace Afree\Catalog;

use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

abstract class CatalogHttp
{
    public const TYPES = ['stockable'=>'Stockable', 'consumable'=>'Consommable', 'service'=>'Service'];
    protected const MONEY = 'regex:/^\d{1,10}(?:\.\d{1,2})?$/D';
    protected const QUANTITY = 'regex:/^\d{1,9}(?:\.\d{1,3})?$/D';

    public function __construct(protected CatalogAccess $access) {}

    protected function org(Request $request): string
    {
        return $request->attributes->get('organization_id');
    }

    protected function table(Request $request, string $table): Builder
    {
        return CatalogQueries::table($this->org($request), $table);
    }

    protected function require(Request $request, string $permission): void
    {
        abort_unless($this->access->allows($request, $permission), 403);
    }

    protected function api(Request $request): bool
    {
        return $request->routeIs('catalog.api.*');
    }

    protected function page(Request $request, string $view, array $data)
    {
        return view('catalog::'.$view, $data + [
            'can' => fn(string $permission): bool => $this->access->allows($request, $permission),
            'types' => self::TYPES,
        ]);
    }

    /** Product input rules shared by manual creation and the CSV importer. */
    protected function productFields(Request $request, ?string $id, bool $automaticReference): array
    {
        if (is_string($request->input('sku'))) {
            $request->merge(['sku'=>CatalogQueries::sku($request->input('sku'))]);
        }
        $required = $id ? ['sometimes','required'] : ['required'];
        $skuPresence = $automaticReference ? ['nullable'] : $required;
        return $request->validate([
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
            'article_image'=>['nullable','file','image','mimetypes:image/jpeg,image/png,image/webp','max:1024','dimensions:max_width=3000,max_height=3000','prohibits:remove_image'],
            'remove_image'=>['sometimes','boolean'],
        ]);
    }

    protected function insertProduct(Request $request, string $id, array $fields): void
    {
        $this->insert($request, 'products', $id, $fields + ['standard_price'=>'0.00', 'currency'=>'XAF']);
    }

    protected function exists(Request $request, string $table)
    {
        return Rule::exists('catalog_'.$table, 'id')->where('organization_id', $this->org($request));
    }

    protected function unique(Request $request, string $table, string $column, ?string $id)
    {
        $rule = Rule::unique('catalog_'.$table, $column)->where('organization_id', $this->org($request));
        return $id ? $rule->ignore($id) : $rule;
    }

    protected function insert(Request $request, string $table, string $id, array $values): void
    {
        DB::table('catalog_'.$table)->insert($values + [
            'id'=>$id, 'organization_id'=>$this->org($request), 'created_at'=>now(), 'updated_at'=>now(),
        ]);
    }

    protected function references(Request $request): array
    {
        return [
            'categories'=>$this->table($request, 'categories')->orderBy('name')->get(),
            'units'=>$this->table($request, 'units')->orderBy('name')->get(),
            'taxRates'=>$this->table($request, 'tax_rates')->orderBy('name')->get(),
            'priceLists'=>$this->table($request, 'price_lists')->orderBy('name')->get(),
        ];
    }
}
