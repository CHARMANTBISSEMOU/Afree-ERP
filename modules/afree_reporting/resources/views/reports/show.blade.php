@extends('afree::layouts.app')
@section('page_title', __($reportCode->labelKey()).' | Afree-ERP')
@section('content')
@php($r = 'reporting::reporting.')
<style>
    .report-filters{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,180px),1fr));gap:.85rem;align-items:end;margin-bottom:1rem}
    .report-filters label{margin-top:0}
    .report-meta{display:flex;flex-wrap:wrap;gap:.55rem;margin-bottom:1rem}
    .report-summary{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,200px),1fr));gap:.9rem;margin-bottom:1.2rem}
</style>

<div class="breadcrumb">
    <a href="{{ route('afree.home') }}">{{ __($r.'common.home') }}</a> /
    <a href="{{ route('reporting.reports.index') }}">{{ __($r.'common.reports') }}</a> /
    {{ __($reportCode->labelKey()) }}
</div>

<div class="pagehead">
    <div>
        <div class="eyebrow">{{ __($r.'common.module') }} · {{ __($r.'common.reports') }}</div>
        <h1>{{ __($reportCode->labelKey()) }}</h1>
        <p>{{ __($reportCode->descriptionKey()) }}</p>
    </div>
    @if($canExport && $result !== null)
        <div class="buttons">
            <a class="btn secondary" href="{{ route('reporting.api.reports.export', ['code' => $reportCode->value, 'format' => 'csv'] + $filter->toArray()) }}">
                {{ __($r.'common.export_csv') }}
            </a>
            <a class="btn" href="{{ route('reporting.api.reports.export', ['code' => $reportCode->value, 'format' => 'pdf'] + $filter->toArray()) }}">
                {{ __($r.'common.export_pdf') }}
            </a>
        </div>
    @endif
</div>

<div class="paper" style="margin-bottom: 1rem;">
    <form method="get" action="{{ route('reporting.reports.show', $reportCode->value) }}" class="report-filters">
        <div>
            <label for="date_from">{{ __($r.'filters.date_from') }}</label>
            <input id="date_from" type="date" name="date_from" value="{{ $filter->dateFrom }}">
        </div>
        <div>
            <label for="date_to">{{ __($r.'filters.date_to') }}</label>
            <input id="date_to" type="date" name="date_to" value="{{ $filter->dateTo }}">
        </div>
        <div>
            <label for="timezone">{{ __($r.'filters.timezone') }}</label>
            <select id="timezone" name="timezone">
                @foreach(['Africa/Douala', 'UTC', 'Europe/Paris'] as $tz)
                    <option value="{{ $tz }}" @selected($filter->timezone === $tz)>{{ $tz }}</option>
                @endforeach
                @if(!in_array($filter->timezone, ['Africa/Douala', 'UTC', 'Europe/Paris'], true))
                    <option value="{{ $filter->timezone }}" selected>{{ $filter->timezone }}</option>
                @endif
            </select>
        </div>
        <label>{{ __($r.'filters.currency') }}
            <select name="currency">
                @foreach(['XAF', 'XOF', 'EUR', 'USD'] as $currency)
                    <option @selected($filter->currency === $currency)>{{ $currency }}</option>
                @endforeach
            </select>
        </label>
        <div>
            <button type="submit">{{ __($r.'common.apply_filters') }}</button>
        </div>
    </form>

    @if($errorMessage !== null)
        <div class="error" role="alert">{{ $errorMessage }}</div>
    @elseif($result !== null)
        <div class="report-meta">
            <span class="pill">{{ __($r.'filters.period') }} : {{ $result->filter->periodLabel() }}</span>
            <span class="pill">{{ __($r.'filters.currency') }} : {{ $result->currency }}</span>
            <span class="pill" data-source-status="{{ $result->sourceStatus }}">{{ __($r.'states.'.$result->sourceStatus) }}</span>
            <span class="pill">{{ __($r.'filters.last_updated') }} : {{ $result->lastUpdatedAt ?? __($r.'states.unavailable') }}</span>
        </div>

        @if($result->isSourceUnavailable())
            <div class="alert" role="status">
                <p><strong>{{ __($r.'states.unavailable') }}</strong> — la source métier n’est pas encore active pour cette organisation.</p>
            </div>
        @endif

        <div class="report-summary">
            @foreach($result->summary as $key => $value)
                <div class="dash-card">
                    <span class="metric-label">{{ __($r.'summary.'.$key) }}</span>
                    <strong class="metric-number">
                        @if($result->isSourceUnavailable() || $value === null)
                            {{ __($r.'states.unavailable') }}
                        @elseif(str_contains($key, 'count'))
                            {{ $value }}
                        @else
                            {{ $result->formatAmount($value) }}
                        @endif
                    </strong>
                    <span class="metric-note">{{ __($r.'states.'.$result->sourceStatus) }}</span>
                </div>
            @endforeach
        </div>

        @if(!$result->isSourceUnavailable())
            <div class="document-list">
                <table>
                    <thead>
                        <tr>
                            @foreach($result->columns as $column)
                                <th>{{ $column }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($result->rows as $index => $row)
                            <tr>
                                @foreach($row as $column => $cell)
                                    @php($display = is_int($cell) ? $result->formatAmount($cell) : (string) ($cell ?? __($r.'common.not_provided')))
                                    <td>
                                        @if($column === 1 && isset($sourceLinks[$index]))
                                            <a data-source-document href="{{ $sourceLinks[$index] }}">{{ $display }}</a>
                                        @else
                                            {{ $display }}
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ count($result->columns) }}" class="muted">{{ __($r.'states.active_empty') }}</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @endif
    @endif
</div>
@endsection
