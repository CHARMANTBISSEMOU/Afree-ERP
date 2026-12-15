@extends('afree::layouts.app')

@section('page_title', __('hr::hr.leaves.title').' | Afree-ERP')
@section('content')
<style>.hr-leave-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:1rem;margin:1rem 0}.hr-leave-card{padding:1rem;border:1px solid var(--line);border-radius:.7rem;background:#fff}.hr-leave-form{display:grid;gap:.8rem;max-width:560px}.hr-leave-form label{display:grid;gap:.25rem}.hr-leave-form input,.hr-leave-form select,.hr-leave-form textarea{padding:.6rem;border:1px solid var(--line);border-radius:.45rem}.hr-leave-table{overflow:auto;border:1px solid var(--line);border-radius:.7rem;background:#fff}.hr-leave-table table{width:100%;border-collapse:collapse}.hr-leave-table th,.hr-leave-table td{padding:.7rem;text-align:left;border-bottom:1px solid var(--line)}</style>
<header><div class="eyebrow">{{ __('hr::hr.employees.title') }}</div><h1>{{ __('hr::hr.leaves.title') }}</h1></header>

@if (session('status'))<p role="status">{{ session('status') }}</p>@endif
@if ($errors->any())<div role="alert"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

@if (! $hasEmployeeProfile)
<p class="notice">{{ __('hr::hr.leaves.no_employee_profile') }}</p>
@else
<section class="hr-leave-grid" aria-label="{{ __('hr::hr.leaves.balances') }}">
    @foreach ($balances as $balance)
        <article class="hr-leave-card"><strong>{{ $balance->available_days - $balance->pending_days }} {{ __('hr::hr.leaves.days') }}</strong><div>{{ $balance->year }} · {{ $types->firstWhere('id', $balance->leave_type_id)?->name ?? $balance->leave_type_id }}</div></article>
    @endforeach
</section>
@endif

@if ($canSubmit)
<section class="hr-leave-card">
    <h2>{{ __('hr::hr.leaves.request') }}</h2>
    @if ($types->isEmpty())
        <p>{{ __('hr::hr.leaves.no_types') }}</p>
    @else
        <form class="hr-leave-form" method="post" action="{{ route('hr.leaves.store') }}">
            @csrf
            <label>{{ __('hr::hr.leaves.type') }}<select name="leave_type_id" required>@foreach ($types as $type)<option value="{{ $type->id }}">{{ $type->name }}</option>@endforeach</select></label>
            <label>{{ __('hr::hr.leaves.starts_on') }}<input type="date" name="starts_on" required></label>
            <label>{{ __('hr::hr.leaves.ends_on') }}<input type="date" name="ends_on" required></label>
            <label>{{ __('hr::hr.leaves.reason') }}<textarea name="reason" maxlength="2000"></textarea></label>
            <button type="submit">{{ __('hr::hr.leaves.submit') }}</button>
        </form>
    @endif
</section>
@endif

@if ($managedRequests->isNotEmpty())
<section style="margin-top:1.5rem">
    <h2>{{ __('hr::hr.leaves.team_requests') }}</h2>
    <div class="hr-leave-table"><table>
        <thead><tr><th>{{ __('hr::hr.leaves.employee') }}</th><th>{{ __('hr::hr.leaves.period') }}</th><th>{{ __('hr::hr.leaves.days') }}</th><th>{{ __('hr::hr.leaves.reason') }}</th><th>{{ __('hr::hr.leaves.actions') }}</th></tr></thead>
        <tbody>
        @foreach ($managedRequests as $leave)
            <tr>
                <td>{{ $managedEmployees->get($leave->employee_id)?->full_name ?? $leave->employee_id }}</td>
                <td>{{ $leave->starts_on->format('Y-m-d') }} - {{ $leave->ends_on->format('Y-m-d') }}</td>
                <td>{{ $leave->days }}</td>
                <td>{{ $leave->reason }} @if ($canReadHistory)<a href="{{ route('hr.leaves.history', $leave->id) }}">{{ __('hr::hr.leaves.history') }}</a>@endif</td>
                <td>
                    <form method="post" action="{{ route('hr.leaves.approve', $leave->id) }}" style="display:inline">
                        @csrf
                        <button type="submit">{{ __('hr::hr.leaves.approve') }}</button>
                    </form>
                    <form method="post" action="{{ route('hr.leaves.reject', $leave->id) }}" style="display:grid;gap:.3rem;margin-top:.4rem">
                        @csrf
                        <label>{{ __('hr::hr.leaves.rejection_reason') }}<input type="text" name="decision_note" maxlength="2000" required></label>
                        <button type="submit">{{ __('hr::hr.leaves.reject') }}</button>
                    </form>
                </td>
            </tr>
        @endforeach
        </tbody>
    </table></div>
</section>
@endif

@if ($hasEmployeeProfile)
<section style="margin-top:1.5rem">
    <h2>{{ __('hr::hr.leaves.my_requests') }}</h2>
    @if ($requests->isEmpty())
        <p>{{ __('hr::hr.leaves.empty') }}</p>
    @else
        <div class="hr-leave-table"><table>
            <thead>
                <tr>
                    <th>{{ __('hr::hr.leaves.period') }}</th>
                    <th>{{ __('hr::hr.leaves.days') }}</th>
                    <th>{{ __('hr::hr.leaves.status') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($requests as $leave)
                    <tr>
                        <td>{{ $leave->starts_on->format('Y-m-d') }} - {{ $leave->ends_on->format('Y-m-d') }}</td>
                        <td>{{ $leave->days }}</td>
                        <td>{{ __('hr::hr.leaves.statuses.' . $leave->status) }} @if ($canReadHistory)<a href="{{ route('hr.leaves.history', $leave->id) }}">{{ __('hr::hr.leaves.history') }}</a>@endif</td>
                    </tr>
                @endforeach
            </tbody>
        </table></div>
    @endif
    <div style="margin-top:1rem">{{ $requests->links() }}</div>
</section>
@endif
@endsection
