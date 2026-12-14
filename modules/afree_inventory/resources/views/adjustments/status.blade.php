@php($value = $status instanceof \BackedEnum ? $status->value : (string) $status)
@if($value === 'draft')
<span class="inventory-badge">Brouillon</span>
@elseif($value === 'validated')
<span class="inventory-badge ok">Validé</span>
@else
<span class="inventory-badge muted">Annulé</span>
@endif
