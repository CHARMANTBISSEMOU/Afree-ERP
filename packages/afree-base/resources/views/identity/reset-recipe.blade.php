@extends('afree::layouts.app')
@section('page_title', 'Recommencer la recette | Afree-ERP')
@section('content')
<div class="paper" style="max-width:40rem">
    <h1>Recommencer la recette</h1>
    <p>Vous reviendrez au premier démarrage. La papeterie et les comptes de test ne seront plus dans l’espace actif, mais l’ancienne recette restera archivée dans la base de test. Les autres espaces ne changent pas.</p>
    @error('confirmation')<p class="error" role="alert">{{ $message }}</p>@enderror
    <form method="post" action="{{ route('afree.local-recipe.reset') }}">
        @csrf
        <label for="recipe-confirmation">Saisissez RECOMMENCER pour confirmer</label>
        <input id="recipe-confirmation" name="confirmation" type="text" autocomplete="off" required>
        <div class="buttons">
            <button type="submit">Archiver et recommencer</button>
            <a class="btn secondary" href="{{ route('afree.profile.settings') }}">Annuler</a>
        </div>
    </form>
</div>
@endsection
