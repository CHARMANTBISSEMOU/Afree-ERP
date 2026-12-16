@extends('afree::layouts.app')
@section('page_title', 'Mon pointage | Afree-ERP')
@section('content')
<section class="panel">
    <p><a href="{{ route('afree.profile.settings') }}">Mon profil</a></p>
    <h1>Mon pointage</h1>
    @if ($errors->has('attendance'))
        <p role="alert">{{ $errors->first('attendance') }}</p>
    @endif
    @if ($problem)
        <p role="status">{{ $problem }}</p>
    @elseif ($day)
        <p>Journée du {{ $day['date'] }} ({{ $day['timezone'] }}).</p>
        <p>{{ match ($day['state']) { 'open' => 'Arrivée enregistrée', 'closed' => 'Départ enregistré', default => 'Aucun pointage aujourd’hui' } }}</p>
        @if ($canWrite && $day['state'] !== 'closed')
            <form method="post" action="{{ route($day['state'] === 'open' ? 'hr.attendance.mine.depart' : 'hr.attendance.mine.arrive') }}">
                @csrf
                <button type="submit">{{ $day['state'] === 'open' ? 'Pointer mon départ' : 'Pointer mon arrivée' }}</button>
            </form>
        @endif
    @endif
</section>
@endsection
