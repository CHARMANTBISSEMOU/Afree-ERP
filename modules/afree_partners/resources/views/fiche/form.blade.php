{{-- Formulaire partagé de création et modification ; $partner vaut null en création. --}}
@extends('afree::layouts.app')
@section('page_title', $title.' | Afree-ERP')
@section('content')
@include('partners::directory.styles')
@include('partners::directory.visual')
@php
    $p = 'partners::partners.';
    $supplier = $role === 'supplier';
    $back = route($supplier ? 'partners.suppliers.index' : 'partners.customers.index');
    $roleNames = ['customer' => 'Client', 'supplier' => 'Fournisseur'];
    $isCustomer = (bool) old('is_customer', $partner?->is_customer ?? !$supplier);
    $isSupplier = (bool) old('is_supplier', $partner?->is_supplier ?? $supplier);
@endphp
<div class="pt-workspace {{ $supplier ? 'pt-supplier-view' : '' }}">
    <div class="breadcrumb"><a href="{{ route('afree.home') }}">{{ __($p.'home') }}</a> / <a href="{{ $back }}">{{ $supplier ? 'Fournisseurs' : 'Clients' }}</a> / {{ $title }}</div>
    <header data-afree-intro class="pt-hero {{ $supplier ? 'pt-supplier' : '' }}">
        <div><span class="pt-kicker">{{ $partner ? 'Modifier une fiche' : ($supplier ? 'Achats' : 'Relations clients') }}</span>
            <h1>{{ $title }}</h1>
            <p>{{ $partner ? 'Référence : '.$partner->reference : ($supplier ? 'Enregistrez les coordonnées utiles pour vos commandes.' : 'Enregistrez les coordonnées utiles pour vos ventes et factures.') }}</p>
        </div>
        @unless($partner)<span class="pt-pill">{{ $roleNames[$role] }}</span>@endunless
    </header>
    @if($errors->any())<div class="error" role="alert"><strong>Vérifiez les champs signalés.</strong><ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
    <form method="post" class="pt-stack" action="{{ $action }}">
        @csrf
        @if($partner)
            @method('PUT')
        @else
            <input type="hidden" name="is_customer" value="{{ $supplier ? '0' : '1' }}">
            <input type="hidden" name="is_supplier" value="{{ $supplier ? '1' : '0' }}">
        @endif
        {{-- Identité commune à tous les tiers : type, nom, nom commercial et identifiant fiscal. --}}
        <section class="pt-panel">
            <h2>Identité</h2><p class="pt-intro">Le type et le nom sont nécessaires pour créer la fiche.</p>
            <div class="pt-form-grid">
                <div class="pt-field"><label for="kind">{{ __($p.'fields.kind') }} <span class="pt-opt">(obligatoire)</span></label>
                    <select id="kind" name="kind" required>
                        @foreach(['company','individual'] as $kind)<option value="{{ $kind }}" @selected(old('kind', $partner?->kind->value ?? 'company') === $kind)>{{ __($p.'kind.'.$kind) }}</option>@endforeach
                    </select>
                </div>
                @include('partners::fiche.field', ['field'=>'name','label'=>__($p.'fields.name'),'type'=>'text','required'=>true,'max'=>190,'hint'=>$supplier ? 'Ex. Fournitures du Centre' : 'Ex. Librairie du Marché'])
                @include('partners::fiche.field', ['field'=>'trade_name','label'=>__($p.'fields.trade_name'),'type'=>'text','required'=>false,'max'=>190,'hint'=>''])
                @include('partners::fiche.field', ['field'=>'tax_id','label'=>__($p.'fields.tax_id'),'type'=>'text','required'=>false,'max'=>50,'hint'=>''])
            </div>
        </section>
        {{-- Coordonnées générales, communes aux échanges clients et fournisseurs. --}}
        <section class="pt-panel">
            <h2>Contact principal</h2><p class="pt-intro">Ces coordonnées servent aux échanges généraux.</p>
            <div class="pt-form-grid">
                @include('partners::fiche.field', ['field'=>'email','label'=>__($p.'fields.email'),'type'=>'email','required'=>false,'max'=>190,'hint'=>''])
                @include('partners::fiche.field', ['field'=>'phone','label'=>__($p.'fields.phone'),'type'=>'tel','required'=>false,'max'=>40,'hint'=>''])
                @include('partners::fiche.field', ['field'=>'website','label'=>__($p.'fields.website'),'type'=>'url','required'=>false,'max'=>190,'hint'=>''])
            </div>
        </section>
        @includeIf('partners::referentiels._champ_responsable', ['partner' => $partner, 'panel' => true])
        @if($isCustomer)
        <section class="pt-panel"><h2>Ventes et facturation</h2>
            <div class="pt-form-grid">@include('partners::fiche.field', ['field'=>'customer_billing_email','label'=>'E-mail de facturation','type'=>'email','required'=>false,'max'=>190,'hint'=>'À renseigner si les destinataires des factures sont différents du contact principal. Aucun e-mail ne sera envoyé.'])</div>
        </section>
        @endif
        @if($isSupplier)
        <section class="pt-panel"><h2>Achats et commandes</h2>
            <div class="pt-form-grid">@include('partners::fiche.field', ['field'=>'supplier_order_email','label'=>'E-mail pour les commandes','type'=>'email','required'=>false,'max'=>190,'hint'=>'Indiquez le contact du fournisseur qui reçoit les demandes d’achat. Aucun e-mail ne sera envoyé.'])</div>
        </section>
        @endif
        {{-- À la modification, les droits par rôle déterminent les cases que l'utilisateur peut changer. --}}
        <details class="pt-panel pt-roles" @if($partner && $errors->has('roles')) open @endif>
            <summary>{{ $partner ? 'Rôles et notes' : 'Ajouter une note interne' }}</summary>
            @if($partner)
                <p>Une même fiche peut servir pour les ventes et les achats. Ajoutez le second rôle ici plutôt que de créer un doublon.</p>
                @foreach($roleNames as $key=>$label)
                    @php($field = $key === 'customer' ? 'is_customer' : 'is_supplier')
                    @php($selected = $key === 'customer' ? $isCustomer : $isSupplier)
                    @if($rolePermissions[$key] ?? false)
                        <input type="hidden" name="{{ $field }}" value="0">
                        <label class="checkline"><input type="checkbox" name="{{ $field }}" value="1" @checked($selected)> {{ $label }}</label>
                    @else
                        <input type="hidden" name="{{ $field }}" value="{{ $selected ? '1' : '0' }}">
                    @endif
                @endforeach
            @endif
            <div class="pt-field"><label for="notes">Note interne <span class="pt-opt">(facultative)</span></label>
                <textarea id="notes" name="notes" rows="3" maxlength="5000">{{ old('notes', $partner?->notes) }}</textarea></div>
        </details>
        <div class="pt-actions"><a class="btn secondary" href="{{ $partner ? route('partners.show', $partner->id) : $back }}">{{ __($p.'cancel') }}</a>
            <button type="submit" class="pt-primary" data-afree-action>{{ $partner ? __($p.'edit.submit') : ($supplier ? 'Enregistrer le fournisseur' : 'Enregistrer le client') }}</button></div>
    </form>
</div>
@endsection
