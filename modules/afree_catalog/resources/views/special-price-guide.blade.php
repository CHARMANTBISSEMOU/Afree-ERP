<style>
.fx-guide{display:grid;grid-template-columns:1fr 1fr;gap:1rem;margin:1rem 0 1.4rem}.fx-guide .fx-steps,.fx-guide .fx-example{padding:clamp(1rem,3vw,1.6rem);border-radius:.9rem;border:1px solid #d8e5e3}.fx-guide .fx-steps{background:#fff}.fx-guide .fx-example{background:#fff8e9;border-color:#e8d7b6}.fx-guide .fx-price-achieved{background:#ecf7ed;border-color:#b6dbbc}.fx-guide h2{margin:.35rem 0 .6rem}.fx-guide .fx-eyebrow{text-transform:uppercase;letter-spacing:.075em;font-size:.72rem;font-weight:800;margin:0;color:#65491e}.fx-guide ol{padding-left:1.15rem;margin:.65rem 0 1rem}.fx-try{display:flex;align-items:end;gap:.45rem;flex-wrap:wrap;margin:.9rem 0}.fx-try label{margin:0;font-size:.87rem}.fx-try label input{display:block;width:5.7rem;background:#fff;margin-top:.25rem}.fx-try button{border:1px solid #bd9e69;background:transparent;min-height:2.6rem}.fx-guide output{display:block;font-weight:800;font-size:1.2rem;color:#164d35}.fx-guide p[data-afree-price-reason]{font-size:.88rem;margin-bottom:.2rem}.fx-guide .fx-cta{border-radius:2rem;background:#14634c;margin-right:.6rem}.fx-guide .fx-secondary{font-size:.91rem;font-weight:700}@media(max-width:760px){.fx-guide{grid-template-columns:1fr}}
</style>
<script defer src="{{ asset('js/afree-reperes.js') }}"></script>
<section class="fx-guide" aria-label="Comprendre les tarifs spéciaux" data-afree-intro>
    <div class="fx-steps">
        <p class="fx-eyebrow">Avant de commencer</p>
        <h2>{{ $hasActiveArticle ? 'Définir quand le prix change' : 'Créez d’abord un article' }}</h2>
        <p>Le prix normal reste sur la fiche. Un tarif spécial ne s’applique que si la quantité et les dates que vous choisissez correspondent à la vente.</p>
        <ol><li>Choisissez l’article concerné.</li><li>Indiquez à partir de quelle quantité le prix change.</li><li>Saisissez le nouveau prix par unité, pas le montant à retirer.</li></ol>
        @if(!$hasActiveArticle && $can('product.create'))
            <p><a href="{{ route('catalog.products.create') }}" class="btn fx-cta" data-afree-action>Créer un produit</a>
            <a href="{{ route('catalog.services.create') }}" class="fx-secondary">Créer un service</a></p>
        @endif
    </div>
    <div class="fx-example" data-afree-price-example>
        <p class="fx-eyebrow">Exemple interactif · Aucun enregistrement</p>
        <h2>Un cahier, deux prix</h2>
        <p>Prix normal : 1 000 FCFA. Dès 10 cahiers : 900 FCFA chacun.</p>
        <div class="fx-try"><label for="fx-price-qty">Quantité <input type="number" id="fx-price-qty" min="1" max="99" step="1" value="9"></label>
        <button type="button" class="secondary" data-qty="9">Essayer 9</button>
        <button type="button" class="secondary" data-qty="10">Essayer 10</button></div>
        <div aria-live="polite"><output for="fx-price-qty">1 000 FCFA par cahier</output>
        <p data-afree-price-reason>Prix normal : il faut au moins 10 cahiers pour profiter du tarif volume.</p></div>
    </div>
</section>
