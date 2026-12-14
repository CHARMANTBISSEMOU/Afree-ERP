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
