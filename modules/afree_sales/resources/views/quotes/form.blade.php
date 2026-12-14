@extends('afree::layouts.app')
@section('content')
<div class="container py-4">
    <h1>{{ $quote ? 'Modifier le devis' : 'Nouveau devis' }}</h1>
    <a href="{{ route('sales.quotes.index') }}">Tous les devis</a>
    <form method="GET" class="border p-3 my-3" aria-label="Rechercher dans les listes">
        <label class="form-label">Rechercher un client <input name="client" value="{{ $termCustomer }}" class="form-control"></label>
        <label class="form-label">Rechercher un article <input name="article" value="{{ $termProduct }}" class="form-control"></label>
        <button type="submit" class="btn btn-outline-secondary">Filtrer les listes avant de saisir</button>
    </form>
    @if($errors->any())
        <ul class="alert alert-danger" role="alert">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    @endif
    <form method="POST" action="{{ $quote ? route('sales.quotes.update', $quote->id) : route('sales.quotes.store') }}">
        @csrf
        @if($quote) @method('PATCH') @endif
        <label for="quote-client" class="form-label">Client</label>
        <select required class="form-select" name="customer_id" id="quote-client">
            <option value="">Choisissez un client</option>
            @foreach($customers as $client)
                <option value="{{ $client->id }}" @selected($selected === $client->id)>{{ $client->name }} ({{ $client->reference }})</option>
            @endforeach
        </select>
        <label for="quote-validity" class="form-label mt-3">Valable jusqu’au</label>
        <input required name="valid_until" id="quote-validity" type="date" class="form-control" value="{{ old('valid_until', $quote?->valid_until ?? now()->addDays(30)->toDateString()) }}">
        <div class="mt-3"><strong>Articles du devis</strong><div class="form-text">Prix et taxe sont calculés par le Catalogue lors de l’enregistrement.</div></div>
        <div id="quote-lines" class="mt-2">
            @foreach($lines as $index => $line)
                @include('sales::quotes.line-fields', ['index' => $index, 'line' => $line])
            @endforeach
        </div>
        <template id="quote-line-template">
            @include('sales::quotes.line-fields', ['index' => 'NEW_LINE', 'line' => ['product_id'=>'', 'quantity'=>'1', 'discount_percent'=>'0']])
        </template>
        <button class="btn btn-outline-secondary" type="button" id="quote-add-line">Ajouter une ligne</button><br>
        <label for="quote-notes" class="form-label mt-3">Notes (facultatif)</label>
        <textarea id="quote-notes" name="notes" maxlength="2000" class="form-control">{{ old('notes', $quote?->notes) }}</textarea>
        <button class="btn btn-primary mt-3" type="submit">Enregistrer le brouillon</button>
    </form>
</div>
<script>
(() => {
    const body = document.getElementById('quote-lines');
    const template = document.getElementById('quote-line-template');
    const add = document.getElementById('quote-add-line');
    let next = body.children.length;
    add.addEventListener('click', () => {
        if (body.children.length >= 40) return;
        const row = template.content.cloneNode(true);
        for (const input of row.querySelectorAll('[name]')) input.name = input.name.replace('NEW_LINE', String(next));
        next++;
        body.append(row);
        body.lastElementChild.querySelector('select').focus();
    });
    body.addEventListener('click', (event) => {
        const remove = event.target.closest('[data-remove-line]');
        if (remove && body.children.length > 1) remove.closest('fieldset').remove();
    });
})();
</script>
@endsection
