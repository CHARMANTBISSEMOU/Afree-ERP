@php([$label,$type,$hint,$length,$required] = $field)
@if($canEdit)
    <label for="org-{{ $name }}">{{ $label }} @if($required)<span aria-hidden="true">*</span>@endif</label>
    <input id="org-{{ $name }}" name="{{ $name }}" type="{{ $type }}" placeholder="{{ $hint }}" maxlength="{{ $length }}"
        value="{{ old($name,$profil?->{$name}) }}" @if($required) required @endif
        @if(in_array($name,['pays','ville'],true)) list="org-{{ $name }}-list" autocomplete="off" @endif>
@else
    <dl><dt>{{ $label }}</dt><dd>{{ $profil?->{$name} ?: 'Non renseigné' }}</dd></dl>
@endif
