<label>{{ $label }}
<select name="{{ $field }}" @required(!$optional)>
<option value="">{{ $optional ? ($emptyLabel ?? 'Aucun') : 'Choisir' }}</option>
@foreach($options as $option)
<option value="{{ $option->id }}" @selected(old($field, $current) === $option->id)>{{ $option->name }}</option>
@endforeach
</select></label>
