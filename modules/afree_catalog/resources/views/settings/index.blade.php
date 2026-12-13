@extends('catalog::frame')
@section('catalog')
<h1>Paramètres du catalogue</h1>
<nav class="tools afree-photo-shortcuts" aria-label="Paramètres">
@foreach($visible as $key=>$info)
@continue(in_array($key, ['price-lists', 'price-rules'], true))
<a href="{{ route('catalog.settings.index', ['resource'=>$key]) }}" @if($key === $resource) aria-current="page" @endif>@include('afree::modules.photo-icon',['name' => match($key) {'categories'=>'categories','units'=>'unites','tax-rates'=>'taxes',default=>'parametres'}, 'size'=>25])<span>{{ $info[2] }}</span></a>
@endforeach
</nav>
<div class="paper">
<h2>{{ $visible[$resource][2] }}</h2>
<form method="post" action="{{ $record ? route('catalog.settings.update', [$resource, $record->id]) : route('catalog.settings.store', $resource) }}">
@csrf
@if($record) @method('PATCH') @endif
<label>Nom <input name="name" value="{{ old('name', $record->name ?? '') }}" required maxlength="120"></label>
@switch($resource)
@case('categories')
@include('catalog::select', ['label'=>'Catégorie parente','field'=>'parent_id','options'=>$categories->where('id','!=',$record->id ?? null),'current'=>$record->parent_id ?? null,'optional'=>true])
<label>Préfixe de référence (facultatif) <input name="reference_prefix" value="{{ old('reference_prefix', $record->reference_prefix ?? '') }}" maxlength="8" placeholder="CAH" pattern="[A-Za-z][A-Za-z0-9]{1,7}"></label>
<small class="catalog-help">Exemple : CAH donne CAH-0001, puis CAH-0002.</small>
@break
@case('units')
<label>Code <input name="code" value="{{ old('code', $record->code ?? '') }}" maxlength="20" required></label>
@break
@case('tax-rates')
<label>Taux en % <input name="rate" inputmode="decimal" value="{{ old('rate', $record->rate ?? '') }}" required></label>
@break
@endswitch
<button type="submit">{{ $record ? 'Enregistrer' : 'Ajouter' }}</button>
@if($record)<a href="{{ route('catalog.settings.index', ['resource'=>$resource]) }}">Annuler</a>@endif
</form>
</div>
<div class="paper"><ul>
@forelse($rows as $row)
<li>
{{ $row->name }}
@if(isset($row->parent_id)) · {{ $categories->firstWhere('id', $row->parent_id)?->name }} @endif
@if(isset($row->code)) · {{ $row->code }} @endif
@if(isset($row->rate)) · {{ $row->rate }} % @endif
<a href="{{ route('catalog.settings.index', ['resource'=>$resource, 'edit'=>$row->id]) }}">Modifier</a>
</li>
@empty
<li>Aucun élément configuré.</li>
@endforelse
</ul>
@include('catalog::pagination', ['pager'=>$rows])
</div>
@endsection
