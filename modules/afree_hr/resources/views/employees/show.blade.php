@extends('afree::layouts.app')
@section('page_title', $employee->full_name.' | Afree-ERP')
@section('content')
<div class="breadcrumb"><a href="{{ $canReadEmployees ? route('hr.employees.index') : route('afree.profile.settings') }}">{{ $canReadEmployees ? __('hr::hr.employees.title') : 'Mon profil' }}</a> / {{ $employee->full_name }}</div>
<header class="hero"><div class="eyebrow">{{ $employee->employee_number }}</div><h1>{{ $employee->full_name }}</h1><p>{{ $employee->position?->title ?? '—' }} · {{ __('hr::hr.status.'.$employee->status) }}</p></header>
<section class="panel"><h2>{{ __('hr::hr.employees.profile') }}</h2><dl><dt>{{ __('hr::hr.employees.email') }}</dt><dd>{{ $employee->email ?? '—' }}</dd><dt>{{ __('hr::hr.employees.phone') }}</dt><dd>{{ $employee->phone ?? '—' }}</dd><dt>{{ __('hr::hr.employees.hire_date') }}</dt><dd>{{ $employee->hire_date?->format('d/m/Y') }}</dd><dt>{{ __('hr::hr.employees.termination_date') }}</dt><dd>{{ $employee->termination_date?->format('d/m/Y') ?? '—' }}</dd></dl></section>
@if($canOpenMyLeave)
<div class="buttons"><a class="btn secondary" href="{{ route('hr.leaves.index') }}">Mes congés</a></div>
@endif
@if($canReadContracts)<section class="panel"><h2>{{ __('hr::hr.contracts.title') }}</h2>@forelse($employee->contracts as $contract)<p><strong>{{ $contract->contract_number }}</strong> · {{ $contract->contract_type }} · {{ __('hr::hr.contracts.status.'.$contract->status) }} @if($contract->document_path && $canReadDocuments)<a href="{{ route('api.hr.contracts.document.download',$contract->id) }}">{{ __('hr::hr.contracts.download') }}</a>@endif</p>@empty<p>{{ __('hr::hr.contracts.empty') }}</p>@endforelse</section>@endif
@if($logs->isNotEmpty())<section class="panel"><h2>{{ __('hr::hr.audit.title') }}</h2><ul>@foreach($logs as $log)<li>{{ $log->action }} — {{ \Illuminate\Support\Carbon::parse($log->created_at)->format('d/m/Y H:i') }}</li>@endforeach</ul></section>@endif
@endsection
