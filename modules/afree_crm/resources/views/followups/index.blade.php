@extends('afree::layouts.app')
@section('page_title', 'Relances e-mail | Afree-ERP')
@section('content')
<div class="breadcrumb"><a href="{{ route('crm.leads.index') }}">Prospects</a> / Relances e-mail</div>
<h1>Relances e-mail programmées</h1>
<p class="muted">Envoi automatique par e-mail uniquement, après confirmation et à l’échéance prévue (stockée en UTC).</p>

@if(session('module_status'))
    <p class="notice">{{ session('module_status') }}</p>
@endif

<form method="get" action="{{ route('crm.followups.index') }}" class="tools">
    <select name="etat" aria-label="Filtrer par état">
        <option value="">Tous les états</option>
        @foreach($statuses as $code => $label)
            <option value="{{ $code }}" @selected($currentStatus === $code)>{{ $label }}</option>
        @endforeach
    </select>
    <button type="submit">Filtrer</button>
</form>

@if($followups->isEmpty())
    <p><strong>Aucune relance e-mail programmée.</strong> Ouvrez la fiche d’un prospect disposant d’une adresse e-mail pour en programmer une.</p>
@else
    <div class="document-list">
        <table>
            <thead>
                <tr>
                    <th>Prospect</th>
                    <th>Objet</th>
                    <th>Échéance (UTC)</th>
                    <th>État</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                @foreach($followups as $followup)
                    <tr>
                        <td><a href="{{ route('crm.leads.show', $followup->lead_id) }}">{{ $followup->lead_name }}</a></td>
                        <td>{{ $followup->subject }}</td>
                        <td>{{ \Illuminate\Support\Carbon::parse($followup->scheduled_at, 'UTC')->format('d/m/Y H:i') }} UTC</td>
                        <td><span class="pill">{{ $statuses[$followup->status] ?? $followup->status }}</span></td>
                        <td>
                            @if($canCancel && $followup->status === 'scheduled')
                                <form method="post" action="{{ route('crm.followups.cancel', $followup->id) }}">
                                    @csrf
                                    <button type="submit" class="secondary">Annuler</button>
                                </form>
                            @else
                                —
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    {{ $followups->links() }}
@endif
@endsection
