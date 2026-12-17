@extends('afree::layouts.app')
@section('page_title', 'Importer le personnel CSV | Afree-ERP')
@section('content')
<header class="pagehead">
    <div><div class="eyebrow">Ressources humaines</div><h1>Importer le personnel CSV</h1>
    <p>Créez des dossiers du personnel sans modifier les dossiers existants ni créer de comptes de connexion.</p></div>
    <a class="btn secondary" href="{{ route('hr.employees.index') }}">Revenir au Personnel</a>
</header>
<div class="paper">
    @if($errors->any())
        <ul class="alert danger" role="alert">@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>
    @endif
    <form method="post" action="{{ route('hr.employees.csv.preview') }}" enctype="multipart/form-data">
        @csrf
        <label for="employee-csv-file">Fichier CSV</label>
        <input name="csv" id="employee-csv-file" type="file" accept=".csv,text/csv" required aria-describedby="employee-csv-help">
        <p id="employee-csv-help">UTF-8, 200 lignes maximum. Renseignez le matricule, le prénom, le nom et la date d’embauche (AAAA-MM-JJ). L’e-mail et le code d’un poste actif sont facultatifs.</p>
        <div class="buttons">
            <button type="submit">Analyser le fichier</button>
            <a class="btn secondary" href="{{ route('hr.employees.csv.template') }}">Télécharger le modèle CSV</a>
        </div>
    </form>
</div>
@if($rows !== null)
<section class="paper section-title" aria-label="Aperçu de l’import">
    <h2>Aperçu de l’import</h2>
    @if($token === null)
        <p role="alert">Aucun dossier n’a été créé. Corrigez les lignes signalées avant de relancer l’analyse.</p>
    @else
        <p role="status">{{ count($rows) }} dossier(s) prêt(s) à créer.</p>
    @endif
    <div class="document-list">
        <table>
            <thead><tr><th scope="col">Ligne</th><th scope="col">Matricule</th><th scope="col">Nom</th><th scope="col">Résultat</th></tr></thead>
            <tbody>
            @foreach($rows as $line => $row)
                <tr><td>{{ $line }}</td><td>{{ \Illuminate\Support\Str::limit($row['employee_number'], 40) }}</td><td>{{ \Illuminate\Support\Str::limit($row['first_name'].' '.$row['last_name'], 80) }}</td><td>{{ isset($rowErrors[$line]) ? implode(' ', $rowErrors[$line]) : 'Prêt' }}</td></tr>
            @endforeach
            </tbody>
        </table>
    </div>
    @if($token !== null)
        <form class="section-title" method="post" action="{{ route('hr.employees.csv.confirm') }}">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <button type="submit">Confirmer l’import</button>
        </form>
    @endif
</section>
@endif
@endsection
