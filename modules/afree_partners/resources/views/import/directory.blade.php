@extends('afree::layouts.app')
@php
    $label = $supplier ? 'Fournisseurs' : 'Clients';
    $title = $supplier ? 'Importer des fournisseurs' : 'Importer des clients';
@endphp
@section('page_title', $title.' | Afree-ERP')
@section('content')
@include('partners::directory.styles')
<div class="pt-workspace">
    <div class="breadcrumb"><a href="{{ route('afree.home') }}">Accueil</a> / <a href="{{ $listUrl }}">{{ $label }}</a> / Import CSV</div>
    <header class="pt-hero">
        <div><span class="pt-kicker">{{ $supplier ? 'Achats et approvisionnement' : 'Relations clients' }}</span><h1>{{ $title }}</h1>
            <p>Chargez un fichier CSV pour créer plusieurs fiches dans l’entreprise actuellement sélectionnée.</p></div>
        <a class="btn secondary" href="{{ $listUrl }}">Retour à la liste</a>
    </header>
    <section class="pt-panel pt-stack" aria-labelledby="import-title">
        <div><h2 id="import-title">Fichier CSV</h2>
            <p>Le fichier doit être en UTF-8. Séparateur point-virgule ou virgule accepté. La taille maximale dépend de la configuration PHP du serveur.</p>
            <p><a href="{{ $templateUrl }}" download>Télécharger le modèle CSV</a></p></div>
        <form id="partner-import-form" class="pt-stack" enctype="multipart/form-data" data-upload-url="{{ $uploadUrl }}" data-confirm-url="{{ $confirmUrl }}">
            @csrf
            <div class="pt-field"><label for="partner-import-file">Fichier à importer</label>
                <input id="partner-import-file" name="file" type="file" accept=".csv,text/csv" required aria-describedby="partner-import-help">
                <small id="partner-import-help">Colonnes requises : name, is_customer et is_supplier. {{ $supplier ? 'Pour les fournisseurs, indiquez 0 dans is_customer et 1 dans is_supplier.' : 'Pour les clients, indiquez 1 dans is_customer et 0 dans is_supplier.' }}</small>
            </div>
            <label><input type="checkbox" name="allow_possible_duplicates" value="1"> Autoriser les doublons possibles signalés dans l’aperçu</label>
            <div class="pt-actions" style="justify-content:flex-start">
                <button id="partner-import-preview" class="btn pt-primary" type="submit">Analyser le fichier</button>
                <button id="partner-import-confirm" class="btn pt-primary" type="button" hidden>Confirmer la création</button>
            </div>
        </form>
        <p id="partner-import-message" class="pt-notice" role="status" aria-live="polite" hidden></p>
        <div id="partner-import-report" hidden>
            <h2>Résultat de l’analyse</h2>
            <p id="partner-import-summary"></p>
            <p id="partner-import-errors"></p>
            <div class="pt-table"><table><caption class="pt-sr">Résultat de chaque ligne du CSV</caption>
                <thead><tr><th scope="col">Ligne</th><th scope="col">{{ $supplier ? 'Fournisseur' : 'Client' }}</th><th scope="col">Résultat</th><th scope="col">Détails</th></tr></thead>
                <tbody id="partner-import-rows"></tbody>
            </table></div>
        </div>
    </section>
</div>
<script>
(() => {
    const form = document.getElementById('partner-import-form');
    const fileInput = document.getElementById('partner-import-file');
    const previewButton = document.getElementById('partner-import-preview');
    const confirmButton = document.getElementById('partner-import-confirm');
    const message = document.getElementById('partner-import-message');
    const report = document.getElementById('partner-import-report');
    const summary = document.getElementById('partner-import-summary');
    const rows = document.getElementById('partner-import-rows');
    const errors = document.getElementById('partner-import-errors');
    let importId = null;
    let allowPossibleDuplicates = false;

    function say(text, isError = false) {
        message.textContent = text;
        message.hidden = !text;
        message.setAttribute('role', isError ? 'alert' : 'status');
    }

    async function request(url, options) {
        const response = await fetch(url, options);
        const body = await response.json().catch(() => ({}));
        if (!response.ok) {
            const details = body.detail || body.title || body.message || 'La requête a échoué.';
            const fieldErrors = body.errors ? Object.values(body.errors).flat().join(' ') : '';
            throw new Error(fieldErrors ? `${details} ${fieldErrors}` : details);
        }
        return body.data;
    }

    function render(data) {
        report.hidden = false;
        rows.replaceChildren();
        const state = data.dry_run ? 'Aperçu terminé : aucune fiche n’a encore été créée.' : 'Import terminé.';
        summary.textContent = `${state} ${data.created_rows} à créer/créés, ${data.skipped_rows} ignorés, ${data.failed_rows} en erreur (sur ${data.total_rows} lignes).`;
        errors.replaceChildren();
        if (data.errors_url) {
            const link = document.createElement('a');
            link.href = data.errors_url;
            link.textContent = 'Télécharger le rapport CSV des erreurs';
            errors.append(link);
        }
        for (const row of data.rows) {
            const tr = document.createElement('tr');
            const values = [row.line, row.name || '—', ({created: data.dry_run ? 'Prête à créer' : 'Créée', skipped: 'Ignorée', failed: 'En erreur'})[row.status] || row.status,
                (row.errors || []).map(error => `${error.field}: ${error.code}`).join('; ') || row.reference || '—'];
            for (const value of values) {
                const cell = document.createElement('td');
                cell.textContent = String(value);
                tr.append(cell);
            }
            rows.append(tr);
        }
        importId = data.dry_run && data.status === 'previewed' ? data.id : null;
        confirmButton.hidden = importId === null || data.created_rows === 0;
    }

    form.addEventListener('submit', async event => {
        event.preventDefault();
        const file = fileInput.files[0];
        if (!file) return;
        confirmButton.hidden = true;
        previewButton.disabled = true;
        say('Analyse du fichier en cours…');
        const payload = new FormData();
        payload.append('file', file);
        payload.append('dry_run', '1');
        allowPossibleDuplicates = form.elements.allow_possible_duplicates.checked;
        if (allowPossibleDuplicates) payload.append('allow_possible_duplicates', '1');
        try {
            const data = await request(form.dataset.uploadUrl, {method: 'POST', headers: {'X-CSRF-TOKEN': form.querySelector('input[name="_token"]').value, 'Accept': 'application/json'}, body: payload});
            render(data);
            say('Aperçu prêt. Vérifiez chaque ligne avant de confirmer.');
        } catch (error) {
            report.hidden = true;
            say(error.message, true);
        } finally {
            previewButton.disabled = false;
        }
    });

    confirmButton.addEventListener('click', async () => {
        if (!importId) return;
        confirmButton.disabled = true;
        say('Création des fiches en cours…');
        const payload = new FormData();
        if (allowPossibleDuplicates) payload.append('allow_possible_duplicates', '1');
        try {
            const url = form.dataset.confirmUrl.replace('__IMPORT_ID__', encodeURIComponent(importId));
            const data = await request(url, {method: 'POST', headers: {'X-CSRF-TOKEN': form.querySelector('input[name="_token"]').value, 'Accept': 'application/json'}, body: payload});
            render(data);
            say('Import terminé. Les fiches valides ont été créées dans cette entreprise.');
        } catch (error) {
            say(error.message, true);
        } finally {
            confirmButton.disabled = false;
        }
    });
})();
</script>
@endsection
