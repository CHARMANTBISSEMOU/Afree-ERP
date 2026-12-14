{{-- Onglet Contacts inclus automatiquement par fiche/show.blade.php (tâche B2, issue #88). --}}
@php
    use Afree\Partners\Domain\Contact\Contact;

    $c = 'partners::contacts.';
    $contacts = Contact::query()
        ->forOrganization($partner->organization_id)
        ->forPartner($partner->id)
        ->orderByDesc('is_primary')
        ->orderBy('full_name')
        ->get();
    $editable = ($canUpdate ?? false) && ! $partner->isArchived();
@endphp

<style>
.pt-cards{display:grid;grid-template-columns:repeat(auto-fill,minmax(17.5rem,1fr));gap:.9rem;margin:0 0 1.25rem}
.pt-card{border:1px solid var(--pt-line,#dbe5eb);border-radius:.8rem;padding:1rem;background:#fbfdfe;display:flex;flex-direction:column;gap:.55rem;transition:box-shadow .15s ease,border-color .15s ease}
.pt-card:hover{border-color:#b6d2de;box-shadow:0 .25rem .7rem #164e6312}
.pt-card-primary{border-color:#8ec5d6;background:linear-gradient(180deg,#f2f9fc,#ffffff)}
.pt-card-head{display:flex;justify-content:space-between;align-items:flex-start;gap:.5rem;flex-wrap:wrap}
.pt-card-title{font-weight:750;font-size:1.02rem;color:var(--pt-ink,#163047);margin:0}
.pt-card-sub{font-size:.88rem;color:var(--pt-muted,#4d6071);margin:.15rem 0 0}
.pt-card-meta{display:grid;gap:.3rem;font-size:.9rem;color:var(--pt-ink,#163047);word-break:break-word}
.pt-card-meta a{color:var(--pt-accent,#164e63);text-decoration:none}
.pt-card-meta a:hover{text-decoration:underline}
.pt-card-foot{display:flex;align-items:center;justify-content:space-between;gap:.5rem;flex-wrap:wrap;margin-top:auto;padding-top:.55rem;border-top:1px solid var(--pt-line,#dbe5eb)}
.pt-card details{width:100%}
.pt-card details summary{cursor:pointer;font-weight:650;color:var(--pt-accent,#164e63);font-size:.9rem}
.pt-subform{margin-top:.75rem;padding-top:.75rem;border-top:1px dashed var(--pt-line,#dbe5eb);display:grid;gap:.65rem}
.pt-inline-check{display:flex;align-items:center;gap:.45rem;font-weight:600;color:var(--pt-ink,#163047);cursor:pointer}
.pt-inline-check input{width:auto;min-height:auto}
.pt-add-box{border:1px solid var(--pt-line,#dbe5eb);border-radius:.8rem;padding:1rem 1.1rem;background:#f8fbfd}
.pt-add-box h3{margin:0 0 .8rem;font-size:1rem;color:var(--pt-ink,#163047)}
</style>

@if($contacts->isEmpty())
    <div class="pt-empty" style="margin-bottom:1.1rem">
        <p class="muted">{{ __($c.'empty') }}</p>
    </div>
@else
    <div class="pt-cards">
        @foreach($contacts as $contact)
            <article class="pt-card {{ $contact->is_primary ? 'pt-card-primary' : '' }}" data-contact-id="{{ $contact->id }}">
                <div class="pt-card-head">
                    <div>
                        <h3 class="pt-card-title">{{ $contact->full_name }}</h3>
                        @if($contact->job_title)
                            <p class="pt-card-sub">{{ $contact->job_title }}</p>
                        @endif
                    </div>
                    @if($contact->is_primary)
                        <span class="pt-pill" data-primary="true">{{ __($c.'primary_badge') }}</span>
                    @endif
                </div>

                <div class="pt-card-meta">
                    @if($contact->email)
                        <div><a href="mailto:{{ $contact->email }}">{{ $contact->email }}</a></div>
                    @endif
                    @if($contact->phone)
                        <div><a href="tel:{{ preg_replace('/\s+/', '', $contact->phone) }}">{{ $contact->phone }}</a></div>
                    @endif
                </div>

                @if($editable)
                    <div class="pt-card-foot">
                        <details>
                            <summary>{{ __($c.'edit_action') }}</summary>
                            <form method="post" action="{{ route('partners.contacts.update', [$partner->id, $contact->id]) }}" class="pt-subform">
                                @csrf
                                @method('PUT')
                                <div class="pt-field">
                                    <label for="contact-name-{{ $contact->id }}">{{ __($c.'fields.full_name') }}</label>
                                    <input id="contact-name-{{ $contact->id }}" type="text" name="full_name" value="{{ $contact->full_name }}" required maxlength="190">
                                </div>
                                <div class="pt-field">
                                    <label for="contact-job-{{ $contact->id }}">{{ __($c.'fields.job_title') }}</label>
                                    <input id="contact-job-{{ $contact->id }}" type="text" name="job_title" value="{{ $contact->job_title }}" maxlength="120">
                                </div>
                                <div class="pt-field">
                                    <label for="contact-email-{{ $contact->id }}">{{ __($c.'fields.email') }}</label>
                                    <input id="contact-email-{{ $contact->id }}" type="email" name="email" value="{{ $contact->email }}" maxlength="190">
                                </div>
                                <div class="pt-field">
                                    <label for="contact-phone-{{ $contact->id }}">{{ __($c.'fields.phone') }}</label>
                                    <input id="contact-phone-{{ $contact->id }}" type="tel" name="phone" value="{{ $contact->phone }}" maxlength="40">
                                </div>
                                <input type="hidden" name="is_primary" value="0">
                                <label class="pt-inline-check">
                                    <input type="checkbox" name="is_primary" value="1" @checked($contact->is_primary)>
                                    <span>{{ __($c.'fields.is_primary') }}</span>
                                </label>
                                <div>
                                    <button type="submit" class="btn">{{ __($c.'save_action') }}</button>
                                </div>
                            </form>
                        </details>

                        <form method="post" action="{{ route('partners.contacts.destroy', [$partner->id, $contact->id]) }}" onsubmit="return confirm(@js(__($c.'delete_confirm')))">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="danger">{{ __($c.'delete_action') }}</button>
                        </form>
                    </div>
                @endif
            </article>
        @endforeach
    </div>
@endif

@if($editable)
    <div class="pt-add-box">
        <h3>{{ __($c.'add_title') }}</h3>
        <form method="post" action="{{ route('partners.contacts.store', $partner->id) }}" class="pt-stack">
            @csrf
            <div class="pt-form-grid">
                <div class="pt-field">
                    <label for="new-contact-full-name">{{ __($c.'fields.full_name') }}</label>
                    <input id="new-contact-full-name" type="text" name="full_name" required maxlength="190" placeholder="{{ __($c.'placeholders.full_name') }}">
                </div>
                <div class="pt-field">
                    <label for="new-contact-job-title">{{ __($c.'fields.job_title') }}</label>
                    <input id="new-contact-job-title" type="text" name="job_title" maxlength="120" placeholder="{{ __($c.'placeholders.job_title') }}">
                </div>
                <div class="pt-field">
                    <label for="new-contact-email">{{ __($c.'fields.email') }}</label>
                    <input id="new-contact-email" type="email" name="email" maxlength="190" placeholder="{{ __($c.'placeholders.email') }}">
                </div>
                <div class="pt-field">
                    <label for="new-contact-phone">{{ __($c.'fields.phone') }}</label>
                    <input id="new-contact-phone" type="tel" name="phone" maxlength="40" placeholder="{{ __($c.'placeholders.phone') }}">
                </div>
            </div>
            <input type="hidden" name="is_primary" value="0">
            <label class="pt-inline-check">
                <input type="checkbox" name="is_primary" value="1">
                <span>{{ __($c.'fields.is_primary') }}</span>
            </label>
            <div>
                <button type="submit" class="pt-primary">{{ __($c.'add_action') }}</button>
            </div>
        </form>
    </div>
@endif
