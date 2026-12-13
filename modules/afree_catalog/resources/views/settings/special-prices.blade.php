@extends('catalog::frame')
@section('page_title', 'Tarifs spéciaux | Afree-ERP')
@section('catalog')
<style>
.special-prices { --price-accent: #126357; --price-border: #cfddd7; --price-ink: #15362f; color: var(--price-ink); }
.special-prices .price-hero { padding: clamp(1.2rem, 4vw, 2.4rem); background: #e6f3ec; border: 1px solid var(--price-border); border-radius: 20px; margin-bottom: 1rem; }
.special-prices h1, .special-prices h2, .special-prices h3 { margin: 0 0 .45rem; }
.special-prices p { margin: .45rem 0; }
.special-prices .price-panel { padding: clamp(1rem, 3vw, 1.65rem); margin-bottom: 1rem; border-radius: 16px; }
.special-prices .price-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 13rem), 1fr)); gap: .8rem 1rem; align-items: start; }
.special-prices fieldset { min-width: 0; border: 1px solid var(--price-border); border-radius: 12px; margin: .9rem 0; padding: 1rem; animation: price-appear 150ms ease-out; }
.special-prices legend { padding: 0 .45rem; font-weight: 700; }
.special-prices label { display: block; margin: 0; }
.special-prices input, .special-prices select { width: 100%; }
.special-prices details { margin: 1rem 0; }
.special-prices summary { cursor: pointer; font-weight: 650; }
.special-prices .price-actions { display: flex; align-items: center; flex-wrap: wrap; gap: .65rem 1rem; margin-top: 1rem; }
.special-prices .price-actions button { margin: 0; transition: background-color 150ms ease-out; }
.special-prices .price-actions .price-save { color: #fff; background: var(--price-accent); }
.special-prices .price-actions .price-save:hover { background: #0c4e44; }
.special-prices .price-actions .price-secondary, .special-prices .price-remove { background: #e8f3ee; color: var(--price-ink); }
.special-prices :focus-visible { outline: 2px solid #087768; outline-offset: 3px; }
.special-prices .price-card { border-top: 1px solid var(--price-border); padding: .85rem 0; }
.special-prices .price-card:first-of-type { margin-top: 1rem; }
.special-prices .price-card ul { padding-inline-start: 1.3rem; }
.special-prices .price-card li { margin: .4rem 0; overflow-wrap: anywhere; }
.special-prices .price-note { color: #3c5852; }
@keyframes price-appear { from { opacity: .65; transform: translateY(3px); } }
@media (prefers-reduced-motion: reduce) {
    .special-prices fieldset, .special-prices .price-actions button { animation: none; transition: none; }
}
</style>
<div class="special-prices">
    <header class="price-hero">
        <h1>Tarifs spéciaux</h1>
        <p>Définissez un prix à partir d’une quantité minimale, avec une période facultative.</p>
    </header>
    @include('catalog::special-price-guide', ['hasActiveArticle' => $products->whereNull('archived_at')->isNotEmpty()])
    @if(session('special_price_saved'))
        <p class="paper price-panel" role="status">Tarif enregistré.</p>
    @endif
    @php
        $archived = $record && $products->get($record->product_id)?->archived_at;
        $requestedProduct = request()->query('product');
        $prefill = is_string($requestedProduct) && $products->whereNull('archived_at')->has($requestedProduct)
            ? $requestedProduct
            : null;
        $initial = $record ? (array) $record : ['min_qty' => '1', 'product_id' => $prefill];
        $submitted = old('rules');
        $formRules = is_array($submitted) && $submitted ? array_slice(array_values($submitted), 0, 25) : [$initial];
    @endphp
    <section class="paper price-panel" id="formulaire-tarif" aria-labelledby="titre-formulaire-tarif">
        <h2 id="titre-formulaire-tarif">{{ $record ? 'Modifier la règle' : ($metadata ? 'Modifier le tarif' : ($list ? 'Ajouter des règles à '.$list->name : 'Nouveau tarif')) }}</h2>
        @if($archived)
            <p>Cet article est archivé. Sa règle reste consultable ci-dessous.</p>
        @elseif(!$metadata && $products->whereNull('archived_at')->isEmpty())
            <p>Le formulaire apparaît ici dès que le catalogue contient un produit ou un service actif.</p>
        @else
            <form method="post" action="{{ route('catalog.special-prices.store') }}" data-special-price-form>
                @csrf
                @if($list)<input type="hidden" name="price_list_id" value="{{ $list->id }}">@endif
                @if($record)<input type="hidden" name="rule_id" value="{{ $record->id }}">@endif
                <label>Nom du tarif
                    <input name="name" value="{{ is_string(old('name')) ? old('name') : ($list->name ?? '') }}" required maxlength="120">
                </label>
                <details @if($errors->has('priority')) open @endif>
                    <summary>Options avancées</summary>
                    <label>Priorité
                        <input name="priority" type="number" min="-2147483648" max="2147483647"
                            value="{{ is_scalar(old('priority')) ? old('priority') : ($list->priority ?? 0) }}" required>
                    </label>
                    <p class="price-note">Parmi les règles applicables, une règle client passe avant une règle générale. Viennent ensuite la priorité la plus élevée, puis le seuil de quantité le plus élevé. À égalité, le moteur départage par identifiant de liste, puis de règle, en ordre croissant.</p>
                </details>
                @unless($metadata)
                <p class="price-note">Les nouvelles règles concernent tous les clients. Le ciblage individuel depuis cet écran nécessite un sélecteur fourni par Partenaires.</p>
                <div data-price-rules>
                    @foreach($formRules as $index => $rule)
                        @include('catalog::special-price-rule', ['rule' => is_array($rule) ? $rule : []])
                    @endforeach
                </div>
                @unless($record)
                    <template data-price-template>
                        @include('catalog::special-price-rule', ['index' => '__index__', 'rule' => ['min_qty' => '1']])
                    </template>
                @endunless
                @endunless
                <div class="price-actions">
                    @unless($record || $metadata)
                        <button type="button" class="price-secondary" data-add-price-rule hidden>Ajouter une règle</button>
                    @endunless
                    <button class="price-save" data-afree-action type="submit">Enregistrer le tarif</button>
                    @if($list)<a href="{{ route('catalog.special-prices.index') }}">Annuler</a>@endif
                </div>
            </form>
        @endif
    </section>
    <section class="paper price-panel" aria-labelledby="titre-tarifs-configures">
        <h2 id="titre-tarifs-configures">Tarifs enregistrés</h2>
        @forelse($lists as $saved)
            <article class="price-card">
                <h3>{{ $saved->name }}</h3>
                <a href="{{ route('catalog.special-prices.index', ['list' => $saved->id, 'page' => $lists->currentPage()]) }}#formulaire-tarif">Réutiliser ce tarif</a>
                <a href="{{ route('catalog.special-prices.index', ['list' => $saved->id, 'metadata' => 1, 'page' => $lists->currentPage()]) }}#formulaire-tarif">Modifier le nom ou la priorité</a>
                <ul>
                    @forelse($rules->get($saved->id, []) as $savedRule)
                        @php($article = $products->get($savedRule->product_id))
                        <li>
                            <strong>{{ $article?->name }}</strong>
                            · dès {{ \Afree\Catalog\Domain\Decimal::format((string) $savedRule->min_qty, 3) }}
                            · {{ \Afree\Catalog\Domain\Decimal::format((string) $savedRule->unit_price, 2) }} {{ $article?->currency }} HT
                            · {{ $savedRule->customer_id === null ? 'Tous les clients' : 'Client ciblé' }}
                            @if($savedRule->starts_on) · du {{ $savedRule->starts_on }} @endif
                            @if($savedRule->ends_on) · au {{ $savedRule->ends_on }} @endif
                            @if($article && !$article->archived_at)
                                · <a href="{{ route('catalog.special-prices.index', ['rule' => $savedRule->id, 'page' => $lists->currentPage()]) }}#formulaire-tarif">Modifier la règle</a>
                            @else
                                · Article archivé
                            @endif
                        </li>
                    @empty
                        <li>Aucune règle enregistrée.</li>
                    @endforelse
                </ul>
            </article>
        @empty
            <p>Aucun tarif enregistré.</p>
        @endforelse
        @include('catalog::pagination', ['pager' => $lists])
    </section>
</div>
<script>
(() => {
    const form = document.querySelector('[data-special-price-form]');
    const add = form?.querySelector('[data-add-price-rule]');
    if (!add) return;

    const rules = form.querySelector('[data-price-rules]');
    const template = form.querySelector('[data-price-template]');
    let index = rules.children.length;

    function refresh() {
        add.disabled = rules.children.length >= 25;
        Array.from(rules.children).forEach((row, position) => {
            row.querySelector('legend').textContent = 'Règle ' + (position + 1);
            row.querySelector('[data-remove-price-rule]').hidden = rules.children.length === 1;
        });
    }

    add.hidden = false;
    refresh();
    add.addEventListener('click', () => {
        const row = template.content.firstElementChild.cloneNode(true);
        row.querySelectorAll('[name]').forEach((field) => {
            field.name = field.name.replace('__index__', String(index));
        });
        index += 1;
        rules.append(row);
        refresh();
        rules.lastElementChild.querySelector('select').focus();
    });
    rules.addEventListener('click', (event) => {
        const remove = event.target.closest('[data-remove-price-rule]');
        if (!remove || rules.children.length === 1) return;
        remove.closest('fieldset').remove();
        refresh();
        (add.disabled ? rules.lastElementChild.querySelector('select') : add).focus();
    });
})();
</script>
@endsection
