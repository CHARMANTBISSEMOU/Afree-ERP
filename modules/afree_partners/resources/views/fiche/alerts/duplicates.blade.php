{{-- Alerte « doublon possible » (M2-D, tâche D2). Incluse par fiche/show.blade.php, qui fournit $partner.
     Simple information : aucune action n'est bloquée. Les fiches que l'utilisateur n'a pas le droit de lire sont masquées. --}}
@php
$matches = auth()->check() ? app(\Afree\Partners\Application\Duplicates\DuplicateAlert::class)->forPartner($partner, (int) auth()->id()) : [];
$d = 'partners::duplicates.';
@endphp
@if($matches !== [])
<div class="alert" role="status" data-testid="duplicate-alert">
<p><strong>{{ trans_choice($d.'title', count($matches)) }}</strong></p>
<ul>
@foreach($matches as $match)
<li><a href="{{ route('partners.show', $match->entry->id) }}">{{ $match->entry->name }}</a> · {{ $match->entry->reference }}@if($match->entry->isArchived()) ({{ __($d.'archived') }})@endif — {{ implode(', ', array_map(static fn (string $reason): string => __($d.'reason.'.$reason), $match->reasons)) }}</li>
@endforeach
</ul>
<p>{{ __($d.'hint') }}</p>
</div>
@endif
