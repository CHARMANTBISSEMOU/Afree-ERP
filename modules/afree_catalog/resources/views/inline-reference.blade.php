@foreach([
    'categories'=>['category.manage','Ajouter une catégorie','category_id'],
    'units'=>['unit.manage','Ajouter une unité','unit_id'],
    'tax-rates'=>['taxrate.manage','Ajouter une taxe','tax_rate_id'],
] as $resource => [$permission,$title,$field])
@if($can($permission) && ($resource !== 'tax-rates' || $can('price.update')))
<dialog class="catalog-dialog" id="catalog-add-{{ $resource }}" aria-labelledby="catalog-title-{{ $resource }}">
<h2 id="catalog-title-{{ $resource }}">{{ $title }}</h2>
<form method="post" action="{{ route('catalog.api.resources.store', $resource) }}" data-inline-reference="{{ $field }}">
@csrf
<label>Nom <input name="name" maxlength="120" required autofocus></label>
@if($resource === 'categories')
@include('catalog::select', ['label'=>'Catégorie parente','field'=>'parent_id','options'=>$categories,'current'=>null,'optional'=>true,'emptyLabel'=>'Aucune'])
<label>Préfixe de référence (facultatif) <input name="reference_prefix" maxlength="8" placeholder="CAH" pattern="[A-Za-z][A-Za-z0-9]{1,7}"></label>
<small class="catalog-help">Exemple : CAH donne CAH-0001, puis CAH-0002.</small>
@elseif($resource === 'units')
<label>Code court <input name="code" maxlength="20" required placeholder="PC"></label>
@else
<label>Taux en % <input name="rate" inputmode="decimal" required aria-describedby="catalog-tax-help"></label>
<p id="catalog-tax-help" class="catalog-help">Indiquez votre taux applicable, avec un point si nécessaire. Laissez la sélection « Aucune » si l’article est sans taxe.</p>
@endif
<p data-inline-error role="alert"></p>
<div class="catalog-actions">
<button type="submit">Ajouter</button>
<button type="button" class="secondary" data-close-dialog>Annuler</button>
</div>
</form>
</dialog>
@endif
@endforeach
<script>
(() => {
    const main = document.getElementById('catalog-item-form');
    const notice = document.getElementById('catalog-reference-notice');
    main.querySelector('[name=barcode]').addEventListener('keydown', event => {
        if (event.key === 'Enter') {
            event.preventDefault();
            main.elements.category_id.focus();
        }
    });
    for (const trigger of main.querySelectorAll('[data-add-reference]')) {
        const dialog = document.getElementById('catalog-add-' + trigger.dataset.addReference);
        const form = dialog.querySelector('form');
        const error = dialog.querySelector('[data-inline-error]');
        const submit = form.querySelector('[type=submit]');
        const select = main.elements.namedItem(form.dataset.inlineReference);
        trigger.addEventListener('click', () => dialog.showModal());
        const cancel = dialog.querySelector('[data-close-dialog]');
        cancel.addEventListener('click', () => dialog.close());
        dialog.addEventListener('cancel', event => { if (submit.disabled) event.preventDefault(); });
        form.addEventListener('submit', async event => {
            event.preventDefault();
            submit.disabled = true;
            cancel.disabled = true;
            error.textContent = '';
            const data = new FormData(form);
            try {
                const response = await fetch(form.action, { method:'POST', headers:{ Accept:'application/json' }, body:data });
                const result = await response.json();
                if (!response.ok) {
                    error.textContent = Object.values(result.errors ?? {}).flat().join(' ') || 'Création refusée. Vérifiez vos droits ou reconnectez-vous.';
                    return;
                }
                const label = data.get('name').trim();
                select.add(new Option(label, result.id, false, true));
                if (form.dataset.inlineReference === 'category_id') {
                    form.elements.parent_id.add(new Option(label, result.id));
                }
                form.reset();
                dialog.close();
                select.focus();
                notice.textContent = label + ' a été ajouté et sélectionné.';
            } catch {
                error.textContent = 'La création n’a pas été confirmée. Vérifiez les paramètres du catalogue avant de réessayer.';
            } finally {
                submit.disabled = false;
                cancel.disabled = false;
            }
        });
    }
})();
</script>
