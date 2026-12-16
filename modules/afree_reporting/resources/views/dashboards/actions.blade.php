@if ($actions !== null)
    <section class="pilot-card pilot-exceptions" aria-labelledby="pilot-exceptions-title">
        <p class="pilot-kicker">Suivi opérationnel</p>
        <h2 id="pilot-exceptions-title">À traiter maintenant</h2>
        <p>Alertes actives enregistrées, hors filtres de période et de devise.</p>

        <div class="pilot-exceptions__grid">
            @foreach ($actions['groups'] as $group)
                <section class="pilot-exceptions__group">
                    <h3>{{ $group['title'] }}</h3>
                    @if ($group['count'] === null)
                        <p>Données indisponibles</p>
                    @elseif ($group['count'] === 0)
                        <p>Aucune alerte active enregistrée.</p>
                    @else
                        <p><strong>{{ $group['count'] }}</strong> {{ $group['count'] === 1 ? 'alerte active' : 'alertes actives' }}</p>
                        <ul>
                            @foreach ($group['rows'] as $message)
                                <li>{{ $message }}</li>
                            @endforeach
                        </ul>
                        @if ($group['count'] > count($group['rows']))
                            <p>Dernières alertes affichées : {{ count($group['rows']) }} sur {{ $group['count'] }}.</p>
                        @endif
                    @endif
                </section>
            @endforeach
        </div>

        @if ($actions['link'] !== null)
            <a class="pilot-action" href="{{ $actions['link'] }}">Ouvrir le registre des alertes</a>
        @endif
    </section>
@endif
