@extends('catalog::frame')
@section('catalog')
<div class="pagehead">
    <div>
        <h1>Importer {{ $section === 'services' ? 'des services' : 'des produits' }} en CSV</h1>
        <p>Crée des fiches. Les fiches existantes ne sont ni remplacées ni modifiées.</p>
    </div>
    <a class="btn secondary" href="{{ route('catalog.'.$section.'.index') }}">Revenir à la liste</a>
</div>
<div class="paper">
    <form method="post" action="{{ route('catalog.'.$section.'.csv.preview') }}" enctype="multipart/form-data">
        @csrf
        <label for="catalog-csv-file">Fichier CSV</label>
        <input id="catalog-csv-file" name="csv" type="file" accept=".csv,text/csv" required aria-describedby="catalog-csv-help">
        <p id="catalog-csv-help" class="catalog-help">
            Jusqu’à 200 fiches (256 Ko), en UTF-8. Utilisez le modèle et les codes d’unités existants.
            Les catégories et taxes facultatives doivent exister si vous les indiquez.
            @if($section === 'products')
                Pour le type, utilisez <code>stockable</code> ou <code>consumable</code>.
            @else
                Pour le type, utilisez <code>service</code>.
            @endif
        </p>
        <div class="catalog-actions">
            <button type="submit" class="btn">Analyser le fichier</button>
            <a class="btn secondary" href="{{ route('catalog.'.$section.'.csv.template') }}">Télécharger le modèle CSV</a>
        </div>
    </form>
</div>
@if($preview !== null)
<div class="paper">
    <h2>Aperçu de l’import</h2>
    @if($token === null)
        <p role="alert">Aucune fiche ne sera créée. Corrigez les lignes signalées, puis analysez de nouveau le fichier.</p>
    @else
        <p role="status">{{ count($preview) }} fiche(s) prête(s) à importer.</p>
    @endif
    <div class="document-list">
        <table>
            <thead><tr><th scope="col">Ligne</th><th scope="col">Référence interne</th><th scope="col">Nom</th><th scope="col">Résultat</th></tr></thead>
            <tbody>
                @foreach($preview as $entry)
                <tr>
                    <td>{{ $entry['line'] }}</td>
                    <td>{{ Str::limit($entry['row']['sku'], 80) }}</td>
                    <td>{{ Str::limit($entry['row']['name'], 160) }}</td>
                    <td>{{ $entry['errors'] ? implode(' ', $entry['errors']) : 'Prête' }}</td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @if($token !== null)
    <form class="catalog-actions" method="post" action="{{ route('catalog.'.$section.'.csv.confirm') }}">
        @csrf
        <input type="hidden" name="preview_token" value="{{ $token }}">
        <button class="btn" type="submit">Confirmer l’import</button>
    </form>
    @endif
</div>
@endif
@endsection
