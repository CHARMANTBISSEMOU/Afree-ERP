<style>
#historique{margin-top:1rem}#historique h3{margin-bottom:.55rem}#historique .table-responsive{overflow-x:auto}
#historique table{width:100%;border-collapse:collapse;min-width:30rem}
#historique th,#historique td{padding:.55rem .65rem;text-align:left;border-bottom:1px solid var(--line)}
#historique th:last-child,#historique td:last-child{text-align:right;white-space:nowrap}
</style>
<section class="paper" id="historique" aria-labelledby="partner-history-title">
    <h2 id="partner-history-title">{{ __('partners::history.title') }}</h2>
    <p class="muted">{{ __('partners::history.latest') }}</p>
    @foreach($history as $kind => $section)
        <section class="mt-3" data-partner-history="{{ $kind }}">
            <h3>
                {{ __('partners::history.sections.'.$kind) }}
                @if($section !== null)<span class="pill" data-history-count="{{ $section['count'] }}">{{ $section['count'] }}</span>@endif
            </h3>
            @if($section === null)
                <p class="muted">{{ __('partners::history.unavailable') }}</p>
            @elseif($section['rows'] === [])
                <p class="muted">{{ __('partners::history.empty') }}</p>
            @else
                <div class="table-responsive">
                    <table class="table">
                        <thead><tr>
                            @foreach(['reference', 'date', 'status', 'total'] as $field)
                                <th scope="col">{{ __('partners::history.fields.'.$field) }}</th>
                            @endforeach
                        </tr></thead>
                        <tbody>
                        @foreach($section['rows'] as $row)
                            <tr>
                                <td><a href="{{ $row['url'] }}">{{ $row['reference'] ?? __('partners::history.unnumbered') }}</a></td>
                                <td>{{ $row['date'] ?? '—' }}</td>
                                <td>{{ trans('partners::history.statuses.'.$row['status']) === 'partners::history.statuses.'.$row['status'] ? __('partners::history.other_status') : __('partners::history.statuses.'.$row['status']) }}</td>
                                <td>{{ $row['total'] }} {{ $row['currency'] }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    @endforeach
</section>
