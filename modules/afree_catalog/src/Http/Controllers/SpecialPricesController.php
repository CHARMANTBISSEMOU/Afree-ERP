<?php
declare(strict_types=1);

namespace Afree\Catalog\Http\Controllers;

use Afree\Catalog\CatalogHttp;

use Afree\Catalog\Contracts\Events\ProductPriceChanged;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class SpecialPricesController extends CatalogHttp
{
    public function index(Request $request)
    {
        $this->authorizePrices($request);
        $legacyResource = $request->query('resource');
        $legacyEdit = $request->query('edit');
        $record = $this->selection($request, 'price_list_items', $request->query('rule', $legacyResource === 'price-rules' ? $legacyEdit : null));
        $list = $this->selection($request, 'price_lists', $record?->price_list_id ?? $request->query('list', $legacyResource === 'price-lists' ? $legacyEdit : null));
        $products = $this->table($request, 'products')->orderBy('name')->orderBy('id')
            ->get(['id', 'name', 'sku', 'currency', 'archived_at'])->keyBy('id');
        $lists = $this->table($request, 'price_lists')->orderBy('name')->orderBy('id')->paginate(12)
            ->withPath(route('catalog.special-prices.index'));
        $rules = $this->table($request, 'price_list_items')->whereIn('price_list_id', $lists->pluck('id'))
            ->orderBy('min_qty')->orderBy('id')->get()->groupBy('price_list_id');

        $metadata = $list && !$record && ($request->boolean('metadata') || $legacyResource === 'price-lists');
        return $this->page($request, 'settings.special-prices', compact('list', 'record', 'lists', 'rules', 'products', 'metadata'));
    }

    public function save(Request $request)
    {
        $this->authorizePrices($request);
        $identifier = $request->validate([
            'price_list_id' => ['nullable', 'uuid'],
            'rule_id' => ['nullable', 'uuid'],
            'organization_id' => ['missing'],
        ]);
        $listId = $identifier['price_list_id'] ?? null;
        $ruleId = $identifier['rule_id'] ?? null;
        $fields = $request->validate([
            'name' => ['required', 'string', 'max:120', $this->unique($request, 'price_lists', 'name', $listId)],
            'priority' => ['required', 'integer', 'between:-2147483648,2147483647'],
            'rules' => $ruleId ? ['required', 'array', 'size:1'] : [$listId ? 'sometimes' : 'required', 'array', 'min:1', 'max:25'],
            'rules.*' => ['required', 'array:product_id,min_qty,unit_price,starts_on,ends_on,customer_id'],
            'rules.*.product_id' => $ruleId ? ['missing'] : [
                'required', 'uuid', $this->exists($request, 'products')->whereNull('archived_at'),
            ],
            'rules.*.min_qty' => ['required', 'string', self::QUANTITY, 'numeric', 'min:0.001'],
            'rules.*.unit_price' => ['required', 'string', self::MONEY],
            'rules.*.starts_on' => ['nullable', 'date_format:Y-m-d'],
            'rules.*.ends_on' => ['nullable', 'date_format:Y-m-d'],
            'rules.*.customer_id' => ['missing'],
        ], [], [
            'rules.*.product_id' => 'article',
            'rules.*.min_qty' => 'quantité minimale',
            'rules.*.unit_price' => 'prix net unitaire',
            'rules.*.starts_on' => 'date de début',
            'rules.*.ends_on' => 'date de fin',
        ]);
        $fields['rules'] ??= [];
        foreach ($fields['rules'] as $index => $rule) {
            if (isset($rule['starts_on'], $rule['ends_on']) && $rule['ends_on'] < $rule['starts_on']) {
                throw ValidationException::withMessages(["rules.$index.ends_on" => 'La date de fin précède la date de début.']);
            }
        }

        abort_if($ruleId !== null && $listId === null, 404);
        $key = $listId ?? (string) Str::uuid();
        try {
            DB::transaction(function () use ($request, $fields, $key, $listId, $ruleId): void {
                $listQuery = $this->table($request, 'price_lists')->where('id', $key);
                $listFields = ['name' => $fields['name'], 'priority' => $fields['priority']];
                $affected = [];
                if ($listId !== null) {
                    $previous = $listQuery->lockForUpdate()->first() ?? abort(404);
                    $listQuery->update($listFields + ['updated_at' => now()]);
                    if ((int) $previous->priority !== (int) $fields['priority']) {
                        $affected = $this->table($request, 'price_list_items')->where('price_list_id', $key)
                            ->distinct()->pluck('product_id')->all();
                    }
                } else {
                    $this->insert($request, 'price_lists', $key, $listFields);
                }

                $items = $this->table($request, 'price_list_items')->where('price_list_id', $key);
                $record = null;
                if ($ruleId !== null) {
                    $record = (clone $items)->where('id', $ruleId)->lockForUpdate()->first() ?? abort(404);
                }
                $productIds = array_map(fn (array $rule) => $record?->product_id ?? $rule['product_id'], $fields['rules']);
                $active = $this->table($request, 'products')->whereIn('id', $productIds)->whereNull('archived_at')
                    ->orderBy('id')->lockForUpdate()->pluck('id')->all();
                if (array_diff($productIds, $active)) {
                    throw ValidationException::withMessages(['rules' => 'Un article sélectionné est indisponible.']);
                }

                foreach ($fields['rules'] as $rule) {
                    $dates = ['starts_on' => null, 'ends_on' => null];
                    if ($record) {
                        $items->where('id', $record->id)->update($rule + $dates + ['updated_at' => now()]);
                    } else {
                        $this->insert($request, 'price_list_items', (string) Str::uuid(), $rule + $dates + [
                            'price_list_id' => $key,
                            'customer_id' => null,
                        ]);
                    }
                }

                foreach (array_unique(array_merge($affected, $productIds)) as $productId) {
                    event(new ProductPriceChanged($this->org($request), $productId));
                }
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => 'Ce nom est déjà utilisé dans cette entreprise.']);
        }

        return redirect()->route('catalog.special-prices.index')->with('special_price_saved', true);
    }

    private function authorizePrices(Request $request): void
    {
        $this->require($request, 'product.read');
        $this->require($request, 'price.update');
    }

    private function selection(Request $request, string $table, mixed $id): ?object
    {
        abort_unless($id === null || (is_string($id) && Str::isUuid($id)), 404);
        return $id === null ? null : ($this->table($request, $table)->where('id', $id)->first() ?? abort(404));
    }
}
