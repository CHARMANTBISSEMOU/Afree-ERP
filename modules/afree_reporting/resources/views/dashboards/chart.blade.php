@php($chart = \Afree\Reporting\Presentation\DashboardChart::bars($points, $legends, $chartCurrency))
<div class="pilot-chart" data-pilot-chart="{{ $chartId }}">
    <ul class="pilot-legend" aria-label="Légende du graphique">
        @foreach($legends as $key => $label)
            <li><i class="pilot-dot pilot-{{ $key }}" aria-hidden="true"></i>{{ $label }}
                @unless(isset($chart['active'][$key]))<small>Indisponible</small>@endunless
            </li>
        @endforeach
    </ul>
    @if($chart['active'] === [])
        <div class="pilot-chart-empty"><strong>Données indisponibles</strong><span>La source de ce graphique n’est pas disponible pour cette organisation.</span></div>
    @elseif(!$chart['hasValue'])
        <div class="pilot-chart-empty"><strong>Aucune activité sur cette période</strong><span>Les sources disponibles n’ont enregistré aucun montant ni volume pour cette sélection.</span></div>
    @else
        <div class="pilot-chart-scroll" role="region" aria-label="{{ $chartTitle }}" tabindex="0">
            <svg viewBox="0 0 620 246" role="img" aria-label="{{ $chartTitle }}">
                <title>{{ $chartTitle }}</title>
                @foreach($chart['ticks'] as $tick)
                    <line x1="55" x2="603" y1="{{ $tick['y'] }}" y2="{{ $tick['y'] }}" class="pilot-chart-grid"/>
                    <text x="46" y="{{ $tick['y'] + 4 }}" text-anchor="end" class="pilot-chart-label">{{ $tick['label'] }}</text>
                @endforeach
                <line x1="55" x2="603" y1="{{ $chart['zero'] }}" y2="{{ $chart['zero'] }}" class="pilot-chart-baseline"/>
                @foreach($chart['bars'] as $bar)
                    <rect data-pilot-bar="{{ $bar['key'] }}" class="pilot-fill-{{ $bar['key'] }}"
                        x="{{ $bar['x'] }}" y="{{ $bar['y'] }}" width="{{ $bar['width'] }}" height="{{ $bar['height'] }}" rx="1.5">
                        <title>{{ $bar['title'] }}</title>
                    </rect>
                @endforeach
                @foreach($chart['labels'] as $label)
                    <text x="{{ $label['x'] }}" y="235" text-anchor="{{ $label['anchor'] }}"
                        class="pilot-chart-label pilot-chart-xlabel"
                        @if($loop->first || $loop->last || $loop->index === 2) data-pilot-keep-label @endif>{{ $label['text'] }}</text>
                @endforeach
            </svg>
        </div>
    @endif
    @if($chart['active'] !== [])
        <details class="pilot-chart-values">
            <summary>Voir les valeurs</summary>
            <div class="document-list" role="region" aria-label="Valeurs : {{ $chartTitle }}" tabindex="0">
                <table>
                    <thead><tr><th scope="col">Période</th>
                        @foreach($legends as $label)<th scope="col">{{ $label }}</th>@endforeach
                    </tr></thead>
                    <tbody>
                    @foreach($points as $point)
                        <tr><th scope="row">{{ $point['label'] }}</th>
                            @foreach($legends as $key => $_)
                                <td>{{ \Afree\Reporting\Presentation\DashboardChart::value($point[$key] ?? null, $chartCurrency) }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </details>
    @endif
</div>
