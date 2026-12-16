@extends('afree::layouts.app')
@section('page_title', __('hr::hr.employees.title').' | Afree-ERP')
@section('content')
<style>.hr-head{display:flex;justify-content:space-between;gap:1rem;flex-wrap:wrap}.hr-filters{display:flex;gap:.5rem;flex-wrap:wrap;margin:1rem 0}.hr-filters input,.hr-filters select{padding:.6rem;border:1px solid var(--line);border-radius:.45rem}.hr-table{overflow:auto;border:1px solid var(--line);border-radius:.7rem;background:#fff}.hr-table table{width:100%;border-collapse:collapse}.hr-table th,.hr-table td{padding:.7rem;text-align:left;border-bottom:1px solid var(--line)}.hr-state{padding:.2rem .5rem;border-radius:99px;background:#edf3f8}</style>
<header class="hr-head"><div><div class="eyebrow">Ressources humaines</div><h1>{{ __('hr::hr.employees.title') }}</h1><p>{{ __('hr::hr.employees.intro') }}</p></div><a class="btn" href="#employee-list">{{ __('hr::hr.employees.list') }}</a></header>
@php
    $csvContext = app(\Afree\Base\Tenancy\OrganizationContext::class);
    $csvOrg = request()->attributes->get('organization_id');
    $csvUser = (int) auth()->id();
@endphp
@if(is_string($csvOrg) && $csvContext->permits($csvUser, $csvOrg, 'hr.employee.read'))
<div class="buttons" style="margin:.8rem 0">
    @if($csvContext->permits($csvUser, $csvOrg, 'hr.employee.create'))
        <a class="btn secondary" href="{{ route('hr.employees.csv.index') }}">Importer le personnel CSV</a>
    @endif
    <a class="btn secondary" href="{{ route('hr.employees.csv.export', request()->only(['q','status','job_position_id'])) }}">Exporter le personnel CSV</a>
</div>
@endif
@if(session('hr_csv_notice'))<p class="notice" role="status">{{ session('hr_csv_notice') }}</p>@endif
<form class="hr-filters" method="get" action="{{ route('hr.employees.index') }}"><input type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('hr::hr.employees.search') }}" aria-label="{{ __('hr::hr.employees.search') }}"><select name="status"><option value="">{{ __('hr::hr.employees.all_statuses') }}</option>@foreach(['active','terminated'] as $s)<option value="{{ $s }}" @selected(request('status')===$s)>{{ __('hr::hr.status.'.$s) }}</option>@endforeach</select><select name="job_position_id"><option value="">{{ __('hr::hr.employees.all_positions') }}</option>@foreach($positions as $p)<option value="{{ $p->id }}" @selected(request('job_position_id')===$p->id)>{{ $p->title }}</option>@endforeach</select><button class="secondary" type="submit">{{ __('hr::hr.common.filter') }}</button><a class="btn secondary" href="{{ route('hr.employees.index') }}">{{ __('hr::hr.common.reset') }}</a></form>
<div id="employee-list" class="hr-table"><table><thead><tr><th>{{ __('hr::hr.employees.number') }}</th><th>{{ __('hr::hr.employees.name') }}</th><th>{{ __('hr::hr.employees.position') }}</th><th>{{ __('hr::hr.employees.email') }}</th><th>{{ __('hr::hr.employees.status') }}</th><th></th></tr></thead><tbody>@forelse($employees as $e)<tr><td>{{ $e->employee_number }}</td><td><strong>{{ $e->full_name }}</strong></td><td>{{ $e->position?->title ?? '—' }}</td><td>{{ $e->email ?? '—' }}</td><td><span class="hr-state">{{ __('hr::hr.status.'.$e->status) }}</span></td><td><a href="{{ route('hr.employees.show',$e->id) }}">{{ __('hr::hr.common.open') }}</a></td></tr>@empty<tr><td colspan="6">{{ __('hr::hr.employees.empty') }}</td></tr>@endforelse</tbody></table></div>
<div style="margin-top:1rem">{{ $employees->links() }}</div>
@endsection
