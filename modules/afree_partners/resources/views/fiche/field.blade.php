{{-- Champ de formulaire réutilisable : label, valeur précédente, état invalide et aide/erreur. --}}
<div class="pt-field">
    <label for="{{ $field }}">{{ $label }} <span class="pt-opt">({{ $required ? 'obligatoire' : 'facultatif' }})</span></label>
    <input id="{{ $field }}" name="{{ $field }}" type="{{ $type }}" maxlength="{{ $max }}" value="{{ old($field, $partner?->{$field}) }}" @required($required) @if($errors->has($field)) aria-invalid="true" @endif @if($hint !== '' || $errors->has($field)) aria-describedby="{{ $field }}-help" @endif>
    @if($hint !== '' || $errors->has($field))
        <small id="{{ $field }}-help">@error($field)<span class="pt-error">{{ $message }}</span>@else{{ $hint }}@enderror</small>
    @endif
</div>
