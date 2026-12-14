{{-- Écran de gestion des catégories et conditions de paiement (tâche B4, issue #90). --}}
@extends('afree::layouts.app')
@section('page_title', __('partners::referentials.title').' | Afree-ERP')
@section('content')
@php($r = 'partners::referentials.')
@include('partners::directory.styles')
<div class="pt-workspace">
    <div class="breadcrumb">
        <a href="{{ route('afree.home') }}">{{ __('partners::partners.home') }}</a> /
        <a href="{{ route('partners.customers.index') }}">{{ __('partners::partners.module') }}</a> /
        {{ __($r.'title') }}
    </div>

    <header class="pt-hero">
        <div>
            <span class="pt-kicker">{{ __($r.'eyebrow') }}</span>
            <h1>{{ __($r.'title') }}</h1>
            <p>{{ __($r.'subtitle') }}</p>
        </div>
    </header>

    @if(session('module_status'))
        <div class="pt-notice" role="status" style="margin-bottom:1rem">{{ session('module_status') }}</div>
    @endif
    @if($errors->any())
        <div class="error" role="alert" style="margin-bottom:1rem">
            <ul>@foreach($errors->all() as $err)<li>{{ $err }}</li>@endforeach</ul>
        </div>
    @endif

    <div class="pt-grid">
        {{-- Section Catégories --}}
        <section class="pt-panel">
            <h2>{{ __($r.'categories_title') }}</h2>
            @if($categories->isEmpty())
                <p class="muted">{{ __($r.'categories_empty') }}</p>
            @else
                <div class="pt-table" style="margin-bottom:1rem">
                    <table>
                        <thead>
                            <tr>
                                <th>{{ __($r.'fields.category_name') }}</th>
                                <th>{{ __('partners::partners.fields.status') }}</th>
                                <th>{{ __($r.'edit') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($categories as $category)
                                <tr>
                                    <td class="pt-name">{{ $category->name }}</td>
                                    <td>
                                        <span class="pt-pill {{ $category->is_active ? '' : 'pt-archived' }}">
                                            {{ __($r.($category->is_active ? 'active' : 'inactive')) }}
                                        </span>
                                    </td>
                                    <td>
                                        <details>
                                            <summary>{{ __($r.'edit') }}</summary>
                                            <form method="post" action="{{ route('partners.referentials.categories.update', $category->id) }}" class="pt-stack" style="margin-top:.5rem">
                                                @csrf
                                                @method('PUT')
                                                <div class="pt-field">
                                                    <label for="cat-name-{{ $category->id }}">{{ __($r.'fields.category_name') }}</label>
                                                    <input id="cat-name-{{ $category->id }}" type="text" name="name" value="{{ $category->name }}" required maxlength="120">
                                                </div>
                                                <input type="hidden" name="is_active" value="0">
                                                <label><input type="checkbox" name="is_active" value="1" @checked($category->is_active)> {{ __($r.'fields.is_active') }}</label>
                                                <button type="submit" class="btn">{{ __($r.'save') }}</button>
                                            </form>
                                        </details>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            <form method="post" action="{{ route('partners.referentials.categories.store') }}" class="pt-stack">
                @csrf
                <div class="pt-field">
                    <label for="new-category-name">{{ __($r.'add_category') }}</label>
                    <input id="new-category-name" type="text" name="name" required maxlength="120" placeholder="{{ __($r.'placeholders.category_name') }}">
                </div>
                <input type="hidden" name="is_active" value="1">
                <div><button type="submit" class="pt-primary">{{ __($r.'add_category') }}</button></div>
            </form>
        </section>

        {{-- Section Conditions de paiement --}}
        <section class="pt-panel">
            <h2>{{ __($r.'payment_terms_title') }}</h2>
            @if($paymentTerms->isEmpty())
                <p class="muted">{{ __($r.'payment_terms_empty') }}</p>
            @else
                <div class="pt-table" style="margin-bottom:1rem">
                    <table>
                        <thead>
                            <tr>
                                <th>{{ __($r.'fields.code') }}</th>
                                <th>{{ __($r.'fields.label') }}</th>
                                <th>{{ __($r.'fields.days') }}</th>
                                <th>{{ __('partners::partners.fields.status') }}</th>
                                <th>{{ __($r.'edit') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($paymentTerms as $term)
                                <tr>
                                    <td class="pt-name">{{ $term->code }}</td>
                                    <td>{{ $term->label }}</td>
                                    <td>{{ __($r.'days_unit', ['days' => $term->days]) }}</td>
                                    <td>
                                        <span class="pt-pill {{ $term->is_active ? '' : 'pt-archived' }}">
                                            {{ __($r.($term->is_active ? 'active' : 'inactive')) }}
                                        </span>
                                    </td>
                                    <td>
                                        <details>
                                            <summary>{{ __($r.'edit') }}</summary>
                                            <form method="post" action="{{ route('partners.referentials.payment_terms.update', $term->id) }}" class="pt-stack" style="margin-top:.5rem">
                                                @csrf
                                                @method('PUT')
                                                <div class="pt-field">
                                                    <label for="term-code-{{ $term->id }}">{{ __($r.'fields.code') }}</label>
                                                    <input id="term-code-{{ $term->id }}" type="text" name="code" value="{{ $term->code }}" required maxlength="32">
                                                </div>
                                                <div class="pt-field">
                                                    <label for="term-label-{{ $term->id }}">{{ __($r.'fields.label') }}</label>
                                                    <input id="term-label-{{ $term->id }}" type="text" name="label" value="{{ $term->label }}" required maxlength="120">
                                                </div>
                                                <div class="pt-field">
                                                    <label for="term-days-{{ $term->id }}">{{ __($r.'fields.days') }}</label>
                                                    <input id="term-days-{{ $term->id }}" type="number" name="days" value="{{ $term->days }}" required min="0" max="3650">
                                                </div>
                                                <input type="hidden" name="is_active" value="0">
                                                <label><input type="checkbox" name="is_active" value="1" @checked($term->is_active)> {{ __($r.'fields.is_active') }}</label>
                                                <button type="submit" class="btn">{{ __($r.'save') }}</button>
                                            </form>
                                        </details>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            <form method="post" action="{{ route('partners.referentials.payment_terms.store') }}" class="pt-stack">
                @csrf
                <div class="pt-form-grid">
                    <div class="pt-field">
                        <label for="new-term-code">{{ __($r.'fields.code') }}</label>
                        <input id="new-term-code" type="text" name="code" required maxlength="32" placeholder="{{ __($r.'placeholders.code') }}">
                    </div>
                    <div class="pt-field">
                        <label for="new-term-days">{{ __($r.'fields.days') }}</label>
                        <input id="new-term-days" type="number" name="days" required min="0" max="3650" value="30">
                    </div>
                    <div class="pt-field pt-wide">
                        <label for="new-term-label">{{ __($r.'fields.label') }}</label>
                        <input id="new-term-label" type="text" name="label" required maxlength="120" placeholder="{{ __($r.'placeholders.label') }}">
                    </div>
                </div>
                <input type="hidden" name="is_active" value="1">
                <div><button type="submit" class="pt-primary">{{ __($r.'add_payment_term') }}</button></div>
            </form>
        </section>
    </div>
</div>
@endsection
