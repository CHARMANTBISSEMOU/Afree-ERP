<dialog id="{{ $dialogId }}" data-quick-partner data-select="{{ $selectId }}" data-launcher="{{ $launcherId }}"
    data-success="{{ $success }}" data-status="{{ $statusId }}" class="border rounded-3 p-4"
    aria-labelledby="{{ $dialogId }}-title" style="width:min(95vw,32rem)">
    <form action="{{ $storeUrl }}" method="post">
        @csrf
        <input type="hidden" name="{{ $roleField }}" value="1">
        <h2 id="{{ $dialogId }}-title" class="h4">{{ $title }}</h2>
        <p class="form-text">La fiche sera enregistrée dans Partenaires. La saisie en cours est conservée.</p>
        <label class="form-label" for="{{ $dialogId }}-kind">Type de partenaire</label>
        <select class="form-select" id="{{ $dialogId }}-kind" name="kind">
            <option value="company">Entreprise ou organisation</option><option value="individual">Particulier</option>
        </select>
        <label class="form-label mt-2" for="{{ $dialogId }}-name">Nom</label>
        <input class="form-control" id="{{ $dialogId }}-name" name="name" required maxlength="190" autofocus>
        <label class="form-label mt-2" for="{{ $dialogId }}-tax">Identifiant fiscal (facultatif)</label>
        <input class="form-control" id="{{ $dialogId }}-tax" name="tax_id" maxlength="50">
        <p class="mt-2 mb-0 text-danger" data-partner-error role="alert"></p>
        <div class="d-flex flex-wrap gap-2 mt-3">
            <button class="btn btn-primary" type="submit">Enregistrer et sélectionner</button>
            <button class="btn btn-outline-secondary" type="button" data-partner-close>Annuler</button>
        </div>
    </form>
</dialog>
<script defer src="{{ asset('js/quick-partner.js') }}"></script>
