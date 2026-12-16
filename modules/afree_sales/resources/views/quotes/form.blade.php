@extends('afree::layouts.app')
@section('page_title', __('sales::quotes.title').' | Afree-ERP')
@section('content')
@include('sales::quotes.styles')
<header class="sq-head"><div><div class="eyebrow">{{ __('sales::quotes.eyebrow') }}</div>
    <h1>{{ $quote ? $quote->number : __('sales::quotes.new') }}</h1></div></header>
@if($errors->any())<div class="sq-err" role="alert">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
<form method="get" action="{{ $quote ? route('sales.quotes.edit', $quote->id) : route('sales.quotes.create') }}" class="sq-grid" aria-label="{{ __('sales::quotes.search.label') }}">
    @if(! $quote)<label>{{ __('sales::quotes.search.customer') }}<input name="client" value="{{ $termCustomer }}" maxlength="120"></label>@endif
    <label>{{ __('sales::quotes.search.product') }}<input name="article" value="{{ $termProduct }}" maxlength="120"></label>
    <div class="sq-actions"><button type="submit" class="btn secondary">{{ __('sales::quotes.search.apply') }}</button></div>
</form>
<form method="post" action="{{ $quote ? route('sales.quotes.update', $quote->id) : route('sales.quotes.store') }}">
    @csrf
    @if($quote)@method('PUT')@endif
    <div class="sq-grid">
        @if(! $quote)
        <label>{{ __('sales::quotes.fields.customer') }}
            <select name="customer_id" required>
                <option value="">{{ __('sales::quotes.fields.customer_choose') }}</option>
                @foreach($customers as $c)<option value="{{ $c->id }}" @selected(old('customer_id') === $c->id)>{{ $c->name }} ({{ $c->reference }})</option>@endforeach
            </select></label>
        @else
        <div><strong>{{ __('sales::quotes.fields.customer') }}</strong><br>{{ $quote->customer->name }} ({{ $quote->customer->reference }})</div>
        @endif
        <label>{{ __('sales::quotes.fields.issued_on') }}<input type="date" name="issued_on" required value="{{ old('issued_on', $quote?->issuedOn()->format('Y-m-d') ?? now()->format('Y-m-d')) }}"></label>
        <label>{{ __('sales::quotes.fields.valid_until') }}<input type="date" name="valid_until" required value="{{ old('valid_until', $quote?->validUntil()->format('Y-m-d') ?? now()->addDays(30)->format('Y-m-d')) }}"></label>
    </div>
    <h2>{{ __('sales::quotes.lines_title') }}</h2>
    <p>{{ __('sales::quotes.lines_hint') }}</p>
    @inject('catalogAccess', 'Afree\Base\Tenancy\OrganizationContext')
    @inject('catalogModules', 'Afree\Base\Modules\ModuleLifecycle')
    @php
        $catalogOrg = (string) request()->attributes->get('organization_id');
        $catalogUser = (int) request()->user()->id;
    @endphp
    @if(\Illuminate\Support\Facades\Route::has('catalog.products.create')
        && ($catalogModules->entries($catalogOrg)['afree_catalog']['state'] ?? null) === 'active'
        && $catalogAccess->permits($catalogUser, $catalogOrg, \Afree\Base\Modules\ModuleLifecycle::permission('afree_catalog'))
        && $catalogAccess->permits($catalogUser, $catalogOrg, 'catalog.product.read')
        && $catalogAccess->permits($catalogUser, $catalogOrg, 'catalog.product.create'))
        <p><a class="btn secondary" href="{{ route('catalog.products.create') }}" target="_blank" rel="noopener">{{ app()->isLocale('en') ? 'Add an item to the Catalog' : 'Ajouter un article au Catalogue' }}</a></p>
    @endif
    <div class="sq-table"><table><thead><tr><th>{{ __('sales::quotes.fields.sku') }}</th><th>{{ __('sales::quotes.fields.quantity') }}</th><th>{{ __('sales::quotes.fields.discount') }}</th></tr></thead><tbody id="quote-lines">
    @foreach($rows as $i => $row)<tr>
        <td><input type="search" data-product-search autocomplete="off" placeholder="{{ __('sales::quotes.search.product') }}" maxlength="120"><select name="lines[{{ $i }}][product_id]"><option value="">{{ __('sales::quotes.fields.product_choose') }}</option>@foreach($products as $p)<option value="{{ $p->id }}" @selected(($row['product_id'] ?? '') === $p->id)>{{ $p->sku }} - {{ $p->name }}</option>@endforeach</select>
            <input name="lines[{{ $i }}][sku]" value="{{ $row['sku'] ?? '' }}" maxlength="64" placeholder="{{ __('sales::quotes.fields.sku_alt') }}"></td>
        <td><input name="lines[{{ $i }}][quantity]" value="{{ $row['quantity'] ?? '' }}" inputmode="decimal" maxlength="12" placeholder="1"></td>
        <td><input name="lines[{{ $i }}][discount_percent]" value="{{ $row['discount_percent'] ?? '' }}" inputmode="decimal" maxlength="6" placeholder="0"></td>
    </tr>@endforeach</tbody></table></div>
    <button type="button" class="btn secondary" id="quote-add-line">{{ __('sales::quotes.actions.add_line') }}</button>
    <label style="display:grid;gap:.2rem;margin-top:1rem">{{ __('sales::quotes.fields.notes') }}<textarea name="notes" rows="3" maxlength="2000">{{ old('notes', $quote?->notes()) }}</textarea></label>
    <div class="sq-actions"><button type="submit" class="btn">{{ __('sales::quotes.actions.save') }}</button>
        <a href="{{ $quote ? route('sales.quotes.show', $quote->id) : route('sales.quotes.index') }}">{{ __('sales::quotes.actions.cancel') }}</a></div>
</form>
<script>
(() => {
    const body = document.getElementById('quote-lines');
    const searchUrl = @js(route('sales.quotes.products.search'));
    const bind = (row) => {
        const search = row.querySelector('[data-product-search]');
        const select = row.querySelector('select');
        if (!search || !select) return;
        let timer = null;
        search.addEventListener('input', () => {
            clearTimeout(timer);
            timer = setTimeout(async () => {
                const selected = select.value;
                const kept = [...select.options].find((o) => o.value === selected && selected !== '');
                try {
                    const response = await fetch(searchUrl + '?' + new URLSearchParams({ search: search.value.trim() }), { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                    if (!response.ok) return;
                    const { data } = await response.json();
                    select.replaceChildren(new Option(@js(__('sales::quotes.fields.product_choose')), ''));
                    if (kept && !data.some((p) => p.id === selected)) select.add(kept);
                    data.forEach((p) => select.add(new Option(p.sku + ' - ' + p.name, p.id, false, p.id === selected)));
                } catch (e) { /* la liste existante reste utilisable */ }
            }, 180);
        });
    };
    body.querySelectorAll('tr').forEach(bind);
    document.getElementById('quote-add-line').addEventListener('click', () => {
        const rows = body.querySelectorAll('tr');
        if (rows.length >= 40) return;
        const clone = rows[rows.length - 1].cloneNode(true);
        const index = rows.length;
        clone.querySelectorAll('input, select').forEach((el) => {
            if (el.name) el.name = el.name.replace(/lines\[\d+\]/, 'lines[' + index + ']');
            if (el.tagName === 'SELECT') el.selectedIndex = 0; else el.value = '';
        });
        body.appendChild(clone);
        bind(clone);
    });
})();
</script>
@endsection
