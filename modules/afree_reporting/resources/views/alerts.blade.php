@extends('afree::layouts.app')
@section('page_title', 'Alertes de pilotage | Afree-ERP')

@section('content')
    <section>
        <h1>Alertes de pilotage</h1>
        <ul>
            @forelse ($alerts as $alert)
                <li>{{ $alert->message }}</li>
            @empty
                <li>Aucune alerte active enregistrée.</li>
            @endforelse
        </ul>
        <p>La liste présente les alertes reçues ; elle ne confirme pas à elle seule que tous les stocks sont suffisants.</p>
    </section>
    @if ($lowStockRule !== null)
        <section class="paper" aria-labelledby="stock-alert-title">
            <h2 id="stock-alert-title">Seuil de stock global</h2>
            <p>Quand un produit a également un seuil défini dans Stocks, Pilotage retient le plus bas des deux seuils.</p>
            @unless ($lowStockRule->isActive)
                <p>La règle d’alerte stock est désactivée. Modifier son seuil ne l’active pas.</p>
            @endunless
            <form method="post" action="{{ route('reporting.alerts.stock-threshold') }}">
                @csrf
                <label for="stock-threshold">Seuil global (quantité)</label>
                <input id="stock-threshold" name="threshold" type="text" inputmode="decimal" maxlength="15" required value="{{ old('threshold', $lowStockRule->threshold) }}" @error('threshold') aria-invalid="true" aria-describedby="stock-threshold-error" @enderror>
                @error('threshold')
                    <p class="error" id="stock-threshold-error" role="alert">{{ $message }}</p>
                @enderror
                <div class="buttons"><button type="submit">Enregistrer le seuil</button></div>
            </form>
        </section>
    @endif
@endsection
