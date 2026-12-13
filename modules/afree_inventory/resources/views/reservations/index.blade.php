@extends('inventory::frame')
@section('inventory')
<div class="pagehead">
<div>
<h1>{{ __('inventory::inventory.reservations.title') }}</h1>
<p>{{ __('inventory::inventory.reservations.subtitle') }}</p>
</div>
</div>

<form class="paper" method="get" action="{{ route('inventory.reservations.index') }}" role="search" aria-label="Filtrer les réservations">
<div class="inventory-grid">
<label>{{ __('inventory::inventory.reservations.filter_product') }}
<select name="product_id">
<option value="">{{ __('inventory::inventory.reservations.all_products') }}</option>
@foreach($productFilterOptions as $product)
<option value="{{ $product->id }}" @selected(($filters['product_id'] ?? '') === $product->id)>{{ $product->sku }} — {{ $product->name }}</option>
@endforeach
</select>
</label>
<label>{{ __('inventory::inventory.reservations.filter_warehouse') }}
<select name="warehouse_id">
<option value="">{{ __('inventory::inventory.reservations.all_warehouses') }}</option>
@foreach($warehouseFilters as $warehouse)
<option value="{{ $warehouse->id }}" @selected(($filters['warehouse_id'] ?? '') === $warehouse->id)>{{ $warehouse->name }} ({{ $warehouse->code }})@if($warehouse->status !== 'active') — {{ __('inventory::inventory.reservations.inactive_warehouse') }} @endif</option>
@endforeach
</select>
</label>
<label>{{ __('inventory::inventory.reservations.filter_status') }}
<select name="status">
<option value="">{{ __('inventory::inventory.reservations.all_statuses') }}</option>
@foreach(['reserved', 'released', 'committed'] as $status)
<option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ __('inventory::inventory.reservations.'.$status) }}</option>
@endforeach
</select>
</label>
<label>{{ __('inventory::inventory.reservations.from') }}
<input type="date" name="from" value="{{ $filters['from'] ?? '' }}">
</label>
<label>{{ __('inventory::inventory.reservations.to') }}
<input type="date" name="to" value="{{ $filters['to'] ?? '' }}">
</label>
</div>
<div class="inventory-actions"><button class="btn secondary" type="submit">{{ __('inventory::inventory.reservations.filter') }}</button></div>
</form>

<section class="paper" aria-labelledby="reservation-create-title">
<h2 id="reservation-create-title">{{ __('inventory::inventory.reservations.create') }}</h2>
@if($productOptions === [])<p>{{ __('inventory::inventory.reservations.no_products') }}</p>
@elseif($warehouseOptions->isEmpty())<p>{{ __('inventory::inventory.reservations.no_warehouses') }}</p>
@else
<form method="post" action="{{ route('inventory.reservations.store') }}">
@csrf
<input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
<div class="inventory-grid">
<label>{{ __('inventory::inventory.reservations.product') }}
<select name="product_id" required>
@foreach($productOptions as $product)
<option value="{{ $product->id }}" @selected(old('product_id') === $product->id)>{{ $product->sku }} — {{ $product->name }}</option>
@endforeach
</select>
</label>
<label>{{ __('inventory::inventory.reservations.warehouse') }}
<select name="warehouse_id" required>
@foreach($warehouseOptions as $warehouse)
<option value="{{ $warehouse->id }}" @selected(old('warehouse_id') === $warehouse->id)>{{ $warehouse->name }} ({{ $warehouse->code }})</option>
@endforeach
</select>
</label>
<label>{{ __('inventory::inventory.reservations.quantity') }}
<input type="text" name="quantity" inputmode="decimal" maxlength="32" placeholder="Ex. 4 ou 2.500" value="{{ old('quantity') }}" required>
</label>
<label>{{ __('inventory::inventory.reservations.source') }}
<input type="text" name="source_reference" maxlength="120" placeholder="Référence opaque de Ventes ou Achats" value="{{ old('source_reference') }}" required>
</label>
</div>
<div class="inventory-actions"><button class="btn primary" type="submit">{{ __('inventory::inventory.reservations.reserve') }}</button></div>
</form>
@endif
</section>

<section class="paper" aria-labelledby="reservation-list-title">
<h2 id="reservation-list-title">{{ __('inventory::inventory.reservations.history') }}</h2>
<div class="table-wrap"><table>
<thead><tr><th>{{ __('inventory::inventory.reservations.source') }}</th><th>{{ __('inventory::inventory.reservations.product') }}</th><th>{{ __('inventory::inventory.reservations.quantity') }}</th><th>{{ __('inventory::inventory.reservations.warehouse') }}</th><th>{{ __('inventory::inventory.reservations.status') }}</th><th>{{ __('inventory::inventory.reservations.date') }}</th><th>{{ __('inventory::inventory.reservations.actions') }}</th></tr></thead>
<tbody>
@forelse($rows as $row)
<tr>
<td>{{ $row->source_reference }}</td>
<td>{{ $productLabels[$row->product_id] ?? $row->product_id }}</td>
<td>{{ $row->quantity }}</td>
<td>{{ $row->warehouse_name }} ({{ $row->warehouse_code }})</td>
<td><span class="inventory-badge @if($row->status === 'reserved') ok @else muted @endif">{{ __('inventory::inventory.reservations.'.$row->status) }}</span></td>
<td>{{ \Illuminate\Support\Carbon::parse($row->created_at)->format('d/m/Y H:i') }}</td>
<td>
@if($row->status === 'reserved')
<form class="inventory-inline-form" method="post" action="{{ route('inventory.reservations.release', $row->id) }}">
@csrf<input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
<button class="btn secondary" type="submit">{{ __('inventory::inventory.reservations.release') }}</button>
</form>
<form class="inventory-inline-form" method="post" action="{{ route('inventory.reservations.commit', $row->id) }}">
@csrf<input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
<button class="btn primary" type="submit">{{ __('inventory::inventory.reservations.commit') }}</button>
</form>
@else
<span>{{ __('inventory::inventory.reservations.no_actions') }}</span>
@endif
</td>
</tr>
@empty
<tr><td class="inventory-empty" colspan="7">{{ __('inventory::inventory.reservations.empty') }}</td></tr>
@endforelse
</tbody>
</table></div>
<div>{{ $rows->links() }}</div>
</section>
@endsection
