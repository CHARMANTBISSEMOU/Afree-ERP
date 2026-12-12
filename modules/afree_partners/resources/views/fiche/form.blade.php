{{-- Formulaire commun « Ajouter un client / fournisseur » et « Modifier » (tâches A3 et A4). --}}
@extends('afree::layouts.app')
@section('page_title', $title.' | Afree-ERP')
@section('content')
@php($p = 'partners::partners.')
<div class="breadcrumb"><a href="{{ route('afree.home') }}">{{ __($p.'home') }}</a> / <a href="{{ route('afree.module.page', 'afree_partners') }}">{{ __($p.'module') }}</a> / {{ $title }}</div>
<div class="pagehead"><div><div class="eyebrow">{{ __($p.'show.eyebrow') }}</div><h1>{{ $title }}</h1>
@if($partner)<p>{{ __($p.'fields.reference') }} : <strong>{{ $partner->reference }}</strong></p>@endif</div></div>
<div class="paper">
@if($errors->any())<div class="error" role="alert"><ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
<form method="post" action="{{ $action }}" novalidate>
@csrf
@if($partner) @method('PUT') @endif
<fieldset style="border:1px solid var(--line);border-radius:.6rem;padding:.4rem 1rem .2rem;margin:0"><legend style="font-weight:650;padding:0 .3rem">{{ __($p.'fields.roles') }}</legend>
{{-- Valeur cachée « 0 » : une case décochée envoie quand même le champ, donc l'erreur « au moins un rôle » reste visible. --}}
<input type="hidden" name="is_customer" value="0">
<label class="checkline"><input type="checkbox" name="is_customer" value="1" @checked(old('is_customer', $partner ? $partner->is_customer : $role === 'customer'))>{{ __($p.'fields.is_customer') }}</label>
<input type="hidden" name="is_supplier" value="0">
<label class="checkline"><input type="checkbox" name="is_supplier" value="1" @checked(old('is_supplier', $partner ? $partner->is_supplier : $role === 'supplier'))>{{ __($p.'fields.is_supplier') }}</label>
</fieldset>
<label for="kind">{{ __($p.'fields.kind') }}</label>
<select id="kind" name="kind" required>
@foreach(['company','individual'] as $kind)<option value="{{ $kind }}" @selected(old('kind', $partner?->kind->value ?? 'company') === $kind)>{{ __($p.'kind.'.$kind) }}</option>@endforeach
</select>
@foreach([['name','text',true,190],['trade_name','text',false,190],['tax_id','text',false,50],['email','email',false,190],['phone','tel',false,40],['website','url',false,190]] as [$field,$type,$required,$max])
<label for="{{ $field }}">{{ __($p.'fields.'.$field) }}</label>
<input id="{{ $field }}" name="{{ $field }}" type="{{ $type }}" maxlength="{{ $max }}" value="{{ old($field, $partner?->{$field}) }}" @required($required) @if($errors->has($field)) aria-invalid="true" @endif>
@endforeach
<label for="notes">{{ __($p.'fields.notes') }}</label>
<textarea id="notes" name="notes" rows="4" maxlength="5000" style="width:100%;padding:.61rem .7rem;border:1px solid #90a4b9;border-radius:.42rem;font:inherit">{{ old('notes', $partner?->notes) }}</textarea>
<div class="buttons" style="margin-top:1.2rem"><button type="submit">{{ $partner ? __($p.'edit.submit') : __($p.'create.submit') }}</button>
<a class="btn secondary" href="{{ $partner ? route('partners.show', $partner->id) : route('afree.module.page', 'afree_partners') }}">{{ __($p.'cancel') }}</a></div>
</form>
</div>
@endsection
