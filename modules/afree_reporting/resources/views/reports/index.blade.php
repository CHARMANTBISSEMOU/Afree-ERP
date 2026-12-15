@extends('afree::layouts.app')
@section('page_title', __('reporting::reporting.reports.index_title').' | Afree-ERP')
@section('content')
@php($r = 'reporting::reporting.')
<div class="breadcrumb">
    <a href="{{ route('afree.home') }}">{{ __($r.'common.home') }}</a> / {{ __($r.'common.module') }} / {{ __($r.'common.reports') }}
</div>

<div class="pagehead">
    <div>
        <div class="eyebrow">{{ __($r.'common.module') }}</div>
        <h1>{{ __($r.'reports.index_title') }}</h1>
        <p>{{ __($r.'reports.index_description') }}</p>
    </div>
</div>

<div class="grid" style="margin-bottom: 1.5rem;">
    @foreach($reports as $report)
        <a class="tile" href="{{ route('reporting.reports.show', $report->value) }}">
            <h2>{{ __($report->labelKey()) }}</h2>
            <p>{{ __($report->descriptionKey()) }}</p>
            <span class="more">{{ __($r.'common.open') }}</span>
        </a>
    @endforeach
</div>

<section class="paper">
    <h2>{{ __($r.'common.recent_runs') }}</h2>
    @if($recentRuns->isEmpty())
        <p class="muted">{{ __($r.'common.no_runs') }}</p>
    @else
        <div class="document-list">
            <table>
                <thead>
                    <tr>
                        <th>{{ __($r.'export.report') }}</th>
                        <th>{{ __($r.'export.period') }}</th>
                        <th>Format</th>
                        <th>{{ __($r.'export.source_status') }}</th>
                        <th>{{ __($r.'filters.last_updated') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($recentRuns as $run)
                        <tr>
                            <td>{{ $run->report_code }}</td>
                            <td>{{ ($run->filters['date_from'] ?? '').' → '.($run->filters['date_to'] ?? '').' ('.($run->filters['timezone'] ?? '').')' }}</td>
                            <td><span class="pill">{{ strtoupper($run->format) }}</span></td>
                            <td><span class="pill">{{ __($r.'states.'.$run->source_status) }}</span></td>
                            <td>{{ $run->generated_at?->format('Y-m-d H:i') ?? __($r.'common.not_provided') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>
@endsection
