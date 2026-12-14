{{-- Partial « champs référentiels » remis à la fiche partenaire (tâche B4, issue #90). --}}
@php
    use Afree\Partners\Domain\Referential\PartnerCategory;
    use Afree\Partners\Domain\Referential\PaymentTerm;

    $r = 'partners::referentials.';
    $orgId = $organizationId ?? ($partner?->organization_id ?? (string) request()->attributes->get('organization_id'));
    $categories = $orgId !== ''
        ? PartnerCategory::query()->forOrganization($orgId)->active()->orderBy('name')->get()
        : collect();
    $paymentTerms = $orgId !== ''
        ? PaymentTerm::query()->forOrganization($orgId)->active()->orderBy('days')->orderBy('code')->get()
        : collect();
    $selectedCategory = old('category_id', $partner?->category_id);
    $selectedTerm = old('payment_term_id', $partner?->payment_term_id);
@endphp

<div class="pt-form-grid" data-referential-fields>
    <div class="pt-field">
        <label for="category_id">{{ __($r.'fields.category') }}</label>
        <select id="category_id" name="category_id">
            <option value="">{{ __($r.'none') }}</option>
            @foreach($categories as $category)
                <option value="{{ $category->id }}" @selected($selectedCategory === $category->id)>{{ $category->name }}</option>
            @endforeach
        </select>
    </div>

    <div class="pt-field">
        <label for="payment_term_id">{{ __($r.'fields.payment_term') }}</label>
        <select id="payment_term_id" name="payment_term_id">
            <option value="">{{ __($r.'none') }}</option>
            @foreach($paymentTerms as $term)
                <option value="{{ $term->id }}" @selected($selectedTerm === $term->id)>{{ $term->label }} ({{ __($r.'days_unit', ['days' => $term->days]) }})</option>
            @endforeach
        </select>
    </div>
</div>
