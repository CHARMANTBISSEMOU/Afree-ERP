@extends('afree::layouts.app')
@section('page_title', __('hr::hr.leaves.history').' | Afree-ERP')
@section('content')
<h1>{{ __('hr::hr.leaves.history') }}</h1>
<p><a href="{{ route('hr.leaves.index') }}">{{ __('hr::hr.leaves.title') }}</a></p>
<ul>
@forelse ($history as $entry)
    <li>{{ $entry->created_at }} · {{ __('hr::hr.leaves.statuses.' . $entry->new_status) }} @if ($entry->note) · {{ $entry->note }} @endif</li>
@empty
    <li>{{ __('hr::hr.leaves.empty') }}</li>
@endforelse
</ul>
@endsection
