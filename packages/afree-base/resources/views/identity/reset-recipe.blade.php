@extends('afree::layouts.app')
@section('page_title', 'Réinitialiser l’application | Afree-ERP')
@section('content')
<div class="paper" style="max-width:40rem">
    <h1>Réinitialiser l’application</h1>
    <p>Cette opération efface les données de cette installation, sans archive, puis ouvre l’écran « Premier démarrage ». Les autres espaces ne changent pas.</p>
    @error('confirmation')<p class="error" role="alert">{{ $message }}</p>@enderror
    <form method="post" action="{{ route('afree.local-recipe.reset') }}">
        @csrf
        <label class="checkline">
            <input type="checkbox" name="confirmation" value="1" required>
            Je comprends que les comptes, l’organisation et toutes ses données seront définitivement supprimés.
        </label>
        <div class="buttons">
            <button type="submit">Réinitialiser l’application</button>
            <a class="btn secondary" href="{{ route('afree.profile.settings') }}">Annuler</a>
        </div>
    </form>
</div>
@endsection
