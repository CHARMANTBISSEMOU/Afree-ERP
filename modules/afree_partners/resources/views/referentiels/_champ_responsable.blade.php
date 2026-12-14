{{-- Partial optionnel « responsable commercial » : masqué sans erreur si l'annuaire est indisponible (tâche B5). --}}
@php
    use Afree\Partners\Application\Referential\UserDirectoryGateway;
    use Afree\Partners\Infrastructure\Referential\NullUserDirectory;

    $directory = $userDirectory ?? (app()->bound(UserDirectoryGateway::class)
        ? app(UserDirectoryGateway::class)
        : new NullUserDirectory);

    $orgId = $organizationId ?? ($partner?->organization_id ?? (string) request()->attributes->get('organization_id'));
    $selectedUserId = old('sales_rep_user_id', $partner?->sales_rep_user_id);
@endphp

@if($directory->isAvailable($orgId) && $orgId !== '')
    @if($panel ?? false)
        <section class="pt-panel" data-sales-rep-panel>
            <h2>{{ __('partners::sales_rep.section_title') }}</h2>
            <p class="pt-intro">{{ __('partners::sales_rep.hint') }}</p>
            <div class="pt-form-grid">
                <div class="pt-field" data-sales-rep-field>
                    <label for="sales_rep_user_id">{{ __('partners::sales_rep.label') }}</label>
                    <select id="sales_rep_user_id" name="sales_rep_user_id">
                        <option value="">{{ __('partners::sales_rep.unassigned') }}</option>
                        @foreach($directory->listActiveUsers($orgId) as $userOption)
                            <option value="{{ $userOption->id }}" @selected((string) $selectedUserId === (string) $userOption->id)>
                                {{ $userOption->name }}@if($userOption->email) ({{ $userOption->email }})@endif
                            </option>
                        @endforeach
                    </select>
                    @error('sales_rep_user_id')<small class="pt-error">{{ $message }}</small>@enderror
                </div>
            </div>
        </section>
    @else
        <div class="pt-field" data-sales-rep-field>
            <label for="sales_rep_user_id">{{ __('partners::sales_rep.label') }}</label>
            <select id="sales_rep_user_id" name="sales_rep_user_id">
                <option value="">{{ __('partners::sales_rep.unassigned') }}</option>
                @foreach($directory->listActiveUsers($orgId) as $userOption)
                    <option value="{{ $userOption->id }}" @selected((string) $selectedUserId === (string) $userOption->id)>
                        {{ $userOption->name }}@if($userOption->email) ({{ $userOption->email }})@endif
                    </option>
                @endforeach
            </select>
        </div>
    @endif
@endif
