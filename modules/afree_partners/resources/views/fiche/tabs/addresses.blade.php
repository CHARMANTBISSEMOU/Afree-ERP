{{-- Onglet Adresses inclus automatiquement par fiche/show.blade.php (tâche B3, issue #89). --}}
@php
    use Afree\Partners\Domain\Address\Address;
    use Afree\Partners\Domain\Address\AddressType;

    $a = 'partners::addresses.';
    $addresses = Address::query()
        ->forOrganization($partner->organization_id)
        ->forPartner($partner->id)
        ->orderBy('type')
        ->orderByDesc('is_default')
        ->orderBy('city')
        ->get();
    $editable = ($canUpdate ?? false) && ! $partner->isArchived();
@endphp

<style>
.pt-addr-badges{display:flex;gap:.35rem;flex-wrap:wrap;align-items:center}
.pt-pill-billing{background:#e6f0fa;color:#1b4d82}
.pt-pill-shipping{background:#fef3df;color:#8a4f0a}
</style>

@if($addresses->isEmpty())
    <div class="pt-empty" style="margin-bottom:1.1rem">
        <p class="muted">{{ __($a.'empty') }}</p>
    </div>
@else
    <div class="pt-cards">
        @foreach($addresses as $address)
            <article class="pt-card {{ $address->is_default ? 'pt-card-primary' : '' }}" data-address-id="{{ $address->id }}" data-address-type="{{ $address->type->value }}">
                <div class="pt-card-head">
                    <div class="pt-addr-badges">
                        <span class="pt-pill {{ $address->type === AddressType::Billing ? 'pt-pill-billing' : 'pt-pill-shipping' }}">
                            {{ __($a.'types.'.$address->type->value) }}
                        </span>
                        @if($address->is_default)
                            <span class="pt-pill" data-default="true">{{ __($a.'default_badge') }}</span>
                        @endif
                    </div>
                </div>

                <address class="pt-card-meta" style="font-style:normal">
                    <strong>{{ $address->line1 }}</strong>
                    @if($address->line2)
                        <span>{{ $address->line2 }}</span>
                    @endif
                    <span>{{ trim(($address->postal_code ? $address->postal_code.' ' : '').$address->city) }}@if($address->region), {{ $address->region }}@endif</span>
                    <span><strong>{{ $address->country }}</strong></span>
                </address>

                @if($editable)
                    <div class="pt-card-foot">
                        <details>
                            <summary>{{ __($a.'edit_action') }}</summary>
                            <form method="post" action="{{ route('partners.addresses.update', [$partner->id, $address->id]) }}" class="pt-subform">
                                @csrf
                                @method('PUT')
                                <div class="pt-field">
                                    <label for="addr-type-{{ $address->id }}">{{ __($a.'fields.type') }}</label>
                                    <select id="addr-type-{{ $address->id }}" name="type" required>
                                        @foreach(['billing', 'shipping'] as $typeOption)
                                            <option value="{{ $typeOption }}" @selected($address->type->value === $typeOption)>{{ __($a.'types.'.$typeOption) }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="pt-field">
                                    <label for="addr-line1-{{ $address->id }}">{{ __($a.'fields.line1') }}</label>
                                    <input id="addr-line1-{{ $address->id }}" type="text" name="line1" value="{{ $address->line1 }}" required maxlength="190">
                                </div>
                                <div class="pt-field">
                                    <label for="addr-line2-{{ $address->id }}">{{ __($a.'fields.line2') }}</label>
                                    <input id="addr-line2-{{ $address->id }}" type="text" name="line2" value="{{ $address->line2 }}" maxlength="190">
                                </div>
                                <div class="pt-field">
                                    <label for="addr-city-{{ $address->id }}">{{ __($a.'fields.city') }}</label>
                                    <input id="addr-city-{{ $address->id }}" type="text" name="city" value="{{ $address->city }}" required maxlength="120">
                                </div>
                                <div class="pt-field">
                                    <label for="addr-region-{{ $address->id }}">{{ __($a.'fields.region') }}</label>
                                    <input id="addr-region-{{ $address->id }}" type="text" name="region" value="{{ $address->region }}" maxlength="120">
                                </div>
                                <div class="pt-field">
                                    <label for="addr-postal-{{ $address->id }}">{{ __($a.'fields.postal_code') }}</label>
                                    <input id="addr-postal-{{ $address->id }}" type="text" name="postal_code" value="{{ $address->postal_code }}" maxlength="20">
                                </div>
                                <div class="pt-field">
                                    <label for="addr-country-{{ $address->id }}">{{ __($a.'fields.country') }}</label>
                                    <input id="addr-country-{{ $address->id }}" type="text" name="country" value="{{ $address->country }}" required maxlength="2" pattern="[A-Za-z]{2}">
                                </div>
                                <input type="hidden" name="is_default" value="0">
                                <label class="pt-inline-check">
                                    <input type="checkbox" name="is_default" value="1" @checked($address->is_default)>
                                    <span>{{ __($a.'fields.is_default') }}</span>
                                </label>
                                <div>
                                    <button type="submit" class="btn">{{ __($a.'save_action') }}</button>
                                </div>
                            </form>
                        </details>

                        <form method="post" action="{{ route('partners.addresses.destroy', [$partner->id, $address->id]) }}" onsubmit="return confirm(@js(__($a.'delete_confirm')))">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="danger">{{ __($a.'delete_action') }}</button>
                        </form>
                    </div>
                @endif
            </article>
        @endforeach
    </div>
@endif

@if($editable)
    <div class="pt-add-box">
        <h3>{{ __($a.'add_title') }}</h3>
        <form method="post" action="{{ route('partners.addresses.store', $partner->id) }}" class="pt-stack">
            @csrf
            <div class="pt-form-grid">
                <div class="pt-field">
                    <label for="new-addr-type">{{ __($a.'fields.type') }}</label>
                    <select id="new-addr-type" name="type" required>
                        <option value="billing">{{ __($a.'types.billing') }}</option>
                        <option value="shipping">{{ __($a.'types.shipping') }}</option>
                    </select>
                </div>
                <div class="pt-field">
                    <label for="new-addr-country">{{ __($a.'fields.country') }}</label>
                    <input id="new-addr-country" type="text" name="country" required maxlength="2" pattern="[A-Za-z]{2}" value="CM" placeholder="{{ __($a.'placeholders.country') }}">
                </div>
                <div class="pt-field">
                    <label for="new-addr-line1">{{ __($a.'fields.line1') }}</label>
                    <input id="new-addr-line1" type="text" name="line1" required maxlength="190" placeholder="{{ __($a.'placeholders.line1') }}">
                </div>
                <div class="pt-field">
                    <label for="new-addr-line2">{{ __($a.'fields.line2') }}</label>
                    <input id="new-addr-line2" type="text" name="line2" maxlength="190" placeholder="{{ __($a.'placeholders.line2') }}">
                </div>
                <div class="pt-field">
                    <label for="new-addr-city">{{ __($a.'fields.city') }}</label>
                    <input id="new-addr-city" type="text" name="city" required maxlength="120" placeholder="{{ __($a.'placeholders.city') }}">
                </div>
                <div class="pt-field">
                    <label for="new-addr-region">{{ __($a.'fields.region') }}</label>
                    <input id="new-addr-region" type="text" name="region" maxlength="120" placeholder="{{ __($a.'placeholders.region') }}">
                </div>
                <div class="pt-field">
                    <label for="new-addr-postal">{{ __($a.'fields.postal_code') }}</label>
                    <input id="new-addr-postal" type="text" name="postal_code" maxlength="20" placeholder="{{ __($a.'placeholders.postal_code') }}">
                </div>
            </div>
            <input type="hidden" name="is_default" value="0">
            <label class="pt-inline-check">
                <input type="checkbox" name="is_default" value="1">
                <span>{{ __($a.'fields.is_default') }}</span>
            </label>
            <div>
                <button type="submit" class="pt-primary">{{ __($a.'add_action') }}</button>
            </div>
        </form>
    </div>
@endif
