@extends('afree::layouts.app')

@section('page_title', 'Enregistrer un paiement — Facturation')

@section('content')
@include('billing::payments.styles')

@php
    use Afree\Billing\Domain\Money;
    $oldAllocations = old('allocations', []);
@endphp

<div class="bl-workspace">
    <section class="bl-hero">
        <div>
            <div class="bl-kicker">Facturation · Nouvel encaissement</div>
            <h1>Enregistrer un paiement</h1>
            <p>Enregistrez un règlement complet ou partiel et répartissez-le sur une ou plusieurs factures du même client et de la même devise.</p>
        </div>
        <div class="bl-hero-actions">
            <a class="bl-btn bl-btn--secondary" href="{{ route('billing.payments.index') }}">← Retour aux paiements</a>
        </div>
    </section>

    <nav class="bl-tabs" aria-label="Navigation Facturation">
        <a href="{{ route('billing.payments.index') }}">Paiements</a>
        <a href="{{ route('billing.payments.create') }}" aria-current="page">Enregistrer un paiement</a>
        <a href="{{ route('billing.receivables.index') }}">Impayés &amp; échéances</a>
    </nav>

    <div class="bl-banner" role="note">
        <div>
            <strong>Saisie manuelle sans passerelle externe</strong>
            Sélectionnez le moyen déjà utilisé par le client (espèces, virement, chèque ou Mobile Money). Aucun prélèvement ni passerelle externe n’est exécuté.
        </div>
    </div>

    @if($errors->any())
        <div class="bl-banner bl-banner--error" role="alert">
            <div>
                <strong>Validation du paiement refusée</strong>
                @foreach($errors->all() as $error)
                    <div>{{ $error }}</div>
                @endforeach
            </div>
        </div>
    @endif

    <form method="post" action="{{ route('billing.payments.store') }}" id="payment-form">
        @csrf
        <input type="hidden" name="idempotency_key" value="{{ old('idempotency_key', $defaultIdempotencyKey) }}">

        <div class="bl-entry-grid">
            <div>
                <section class="bl-panel">
                    <div class="bl-panel-head">
                        <h2>1. Informations du règlement</h2>
                    </div>

                    <div class="bl-form-grid">
                        <div class="bl-field bl-wide">
                            <label for="customer_id">Client *</label>
                            <select id="customer_id" name="customer_id" required>
                                <option value="">— Sélectionner un client —</option>
                                @foreach($customers as $customer)
                                    <option value="{{ $customer['id'] }}" @selected($selectedCustomerId === $customer['id'])>
                                        {{ $customer['name'] }}@if($customer['reference'] !== '') ({{ $customer['reference'] }})@endif
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="bl-field">
                            <label for="payment_date">Date du paiement *</label>
                            <input id="payment_date" type="date" name="payment_date" value="{{ old('payment_date', $today) }}" required>
                        </div>

                        <div class="bl-field">
                            <label for="method_code">Méthode de règlement *</label>
                            <select id="method_code" name="method_code" required>
                                @foreach($methods as $method)
                                    <option value="{{ $method->code }}"
                                            data-requires-ref="{{ $method->requires_reference ? '1' : '0' }}"
                                            @selected(old('method_code', 'cash') === $method->code)>
                                        {{ $method->label }}@if($method->requires_reference) (réf. requise)@endif
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="bl-field">
                            <label for="amount">Montant reçu *</label>
                            <input id="amount" type="text" name="amount" inputmode="decimal" value="{{ old('amount', '') }}" placeholder="Ex : 20000" required>
                            <small>Saisissez le montant exact reçu (aucun dépassement toléré).</small>
                        </div>

                        <div class="bl-field">
                            <label for="currency">Devise *</label>
                            <select id="currency" name="currency" required>
                                @foreach($currencies as $code => $meta)
                                    <option value="{{ $code }}"
                                            data-precision="{{ $meta['precision'] }}"
                                            data-symbol="{{ $meta['symbol'] }}"
                                            @selected(old('currency', $defaultCurrency) === $code)>
                                        {{ $meta['label'] }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="bl-field bl-wide">
                            <label for="reference">Référence du justificatif <span id="ref-required-hint" class="muted">(facultatif en espèces)</span></label>
                            <input id="reference" type="text" name="reference" maxlength="120" value="{{ old('reference', '') }}" placeholder="N° bordereau virement, chèque, ID transaction Mobile Money…">
                        </div>

                        <div class="bl-field bl-wide">
                            <label for="notes">Notes internes (optionnel)</label>
                            <textarea id="notes" name="notes" maxlength="1000" placeholder="Précisions sur l’encaissement…">{{ old('notes', '') }}</textarea>
                        </div>
                    </div>
                </section>

                <section class="bl-panel">
                    <div class="bl-panel-head">
                        <h2>2. Imputation sur les factures ouvertes</h2>
                        <button type="button" id="btn-auto-allocate" class="bl-btn bl-btn--secondary bl-btn--sm">Répartir automatiquement (FIFO)</button>
                    </div>

                    @if($invoices !== [])
                        <div class="bl-table-wrap">
                            <table class="bl-table" id="invoices-table">
                                <thead>
                                    <tr>
                                        <th>Facture</th>
                                        <th>Échéance</th>
                                        <th class="bl-num">Total</th>
                                        <th class="bl-num">Déjà payé</th>
                                        <th class="bl-num">Solde dû</th>
                                        <th class="bl-num">Montant à imputer</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($invoices as $idx => $inv)
                                        @php
                                            $oldAmount = '';
                                            if (is_array($oldAllocations)) {
                                                foreach ($oldAllocations as $entry) {
                                                    if (($entry['invoice_id'] ?? '') === $inv['id']) {
                                                        $oldAmount = (string) ($entry['amount'] ?? '');
                                                    }
                                                }
                                            }
                                            if ($oldAmount === '' && $selectedInvoiceId === $inv['id']) {
                                                $oldAmount = Money::toDecimalString($inv['balance_amount'], $inv['currency']);
                                            }
                                        @endphp
                                        <tr class="bl-invoice-row"
                                            data-invoice-id="{{ $inv['id'] }}"
                                            data-customer-id="{{ $inv['customer_id'] }}"
                                            data-currency="{{ $inv['currency'] }}"
                                            data-balance="{{ $inv['balance_amount'] }}"
                                            data-precision="{{ $inv['precision'] }}">
                                            <td>
                                                <span class="bl-strong">{{ $inv['invoice_number'] }}</span>
                                                <span class="bl-sub">{{ $inv['customer_name'] }}</span>
                                                <input type="hidden" name="allocations[{{ $idx }}][invoice_id]" value="{{ $inv['id'] }}" class="bl-inv-id-input">
                                            </td>
                                            <td>
                                                @if($inv['due_date'])
                                                    <span>{{ \Illuminate\Support\Carbon::parse($inv['due_date'])->format('d/m/Y') }}</span>
                                                @else
                                                    <span class="bl-sub">Sans échéance</span>
                                                @endif
                                                @if($inv['is_overdue'])
                                                    <span class="bl-pill bl-pill--overdue">En retard</span>
                                                @elseif($inv['status'] === 'partially_paid')
                                                    <span class="bl-pill bl-pill--partial">Partielle</span>
                                                @else
                                                    <span class="bl-pill bl-pill--issued">Émise</span>
                                                @endif
                                            </td>
                                            <td class="bl-num">{{ $inv['total_formatted'] }}</td>
                                            <td class="bl-num">{{ $inv['paid_formatted'] }}</td>
                                            <td class="bl-num"><strong class="bl-strong">{{ $inv['balance_formatted'] }}</strong></td>
                                            <td class="bl-num">
                                                <input type="text"
                                                       inputmode="decimal"
                                                       name="allocations[{{ $idx }}][amount]"
                                                       value="{{ $oldAmount }}"
                                                       placeholder="0"
                                                       aria-label="Montant imputé sur {{ $inv['invoice_number'] }}"
                                                       class="bl-alloc-input">
                                            </td>
                                            <td>
                                                <button type="button" class="bl-btn bl-btn--secondary bl-btn--sm bl-fill-one">Solder</button>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        <p id="no-eligible-msg" class="bl-sub" hidden style="margin-top:.8rem">Aucune facture ouverte dans cette devise pour le client sélectionné. Le paiement restera en crédit « reste à affecter ».</p>
                    @else
                        <div class="bl-empty">
                            <strong>Aucune facture ouverte à imputer pour le moment</strong>
                            <p>Vous pouvez tout de même enregistrer un règlement client ; il sera conservé comme reste à affecter.</p>
                        </div>
                    @endif
                </section>
            </div>

            <aside class="bl-summary-card" aria-live="polite">
                <h2>Récapitulatif en direct</h2>
                <div class="bl-summary-row">
                    <span>Montant encaissé</span>
                    <strong id="sum-payment">0</strong>
                </div>
                <div class="bl-summary-row">
                    <span>Total imputé aux factures</span>
                    <strong id="sum-allocated">0</strong>
                </div>
                <div class="bl-summary-row">
                    <span>Reste à affecter</span>
                    <strong id="sum-unallocated">0</strong>
                </div>

                <div class="bl-progress" style="margin-top:.85rem;background:#ffffff24">
                    <span id="sum-bar" style="width:0%"></span>
                </div>

                <div id="sum-warning" class="bl-summary-alert" hidden></div>

                <button type="submit" id="btn-submit-payment" class="bl-btn">Enregistrer le paiement</button>
            </aside>
        </div>
    </form>
</div>

<script>
(() => {
    const customerSelect = document.getElementById('customer_id');
    const currencySelect = document.getElementById('currency');
    const methodSelect = document.getElementById('method_code');
    const referenceInput = document.getElementById('reference');
    const refHint = document.getElementById('ref-required-hint');
    const amountInput = document.getElementById('amount');
    const rows = Array.from(document.querySelectorAll('.bl-invoice-row'));
    const noEligibleMsg = document.getElementById('no-eligible-msg');
    const autoBtn = document.getElementById('btn-auto-allocate');
    const sumPaymentEl = document.getElementById('sum-payment');
    const sumAllocatedEl = document.getElementById('sum-allocated');
    const sumUnallocatedEl = document.getElementById('sum-unallocated');
    const sumBarEl = document.getElementById('sum-bar');
    const sumWarningEl = document.getElementById('sum-warning');
    const form = document.getElementById('payment-form');
    const submitBtn = document.getElementById('btn-submit-payment');

    function currentCurrencyMeta() {
        const opt = currencySelect.options[currencySelect.selectedIndex];
        return {
            code: currencySelect.value,
            precision: Number(opt?.dataset.precision || 0),
            symbol: opt?.dataset.symbol || currencySelect.value,
        };
    }

    function parseMinor(raw, precision) {
        const cleaned = String(raw || '').replace(/[\s\u00A0\u202F_]/g, '').replace(',', '.').trim();
        if (!cleaned) return 0;
        if (!/^\d+(?:\.\d+)?$/.test(cleaned)) return NaN;
        const [whole, frac = ''] = cleaned.split('.');
        if (precision === 0) {
            if (/[1-9]/.test(frac)) return NaN;
            return parseInt(whole, 10);
        }
        if (frac.length > precision) return NaN;
        const scale = Math.pow(10, precision);
        return parseInt(whole, 10) * scale + parseInt(frac.padEnd(precision, '0'), 10);
    }

    function formatMinor(minor, precision, symbol) {
        const scale = Math.pow(10, precision);
        if (precision === 0) {
            return minor.toLocaleString('fr-FR') + ' ' + symbol;
        }
        const major = Math.trunc(minor / scale);
        const rem = String(Math.abs(minor % scale)).padStart(precision, '0');
        return major.toLocaleString('fr-FR') + ',' + rem + ' ' + symbol;
    }

    function toInputString(minor, precision) {
        if (precision === 0) return String(minor);
        const scale = Math.pow(10, precision);
        const major = Math.trunc(minor / scale);
        const rem = String(minor % scale).padStart(precision, '0');
        return `${major}.${rem}`;
    }

    function syncMethodRequirement() {
        const opt = methodSelect.options[methodSelect.selectedIndex];
        const req = opt?.dataset.requiresRef === '1';
        referenceInput.required = req;
        refHint.textContent = req ? '(obligatoire pour ce moyen de paiement)' : '(facultatif en espèces)';
    }

    function filterInvoices() {
        const cust = customerSelect.value;
        const curr = currencySelect.value;
        let visibleCount = 0;

        rows.forEach((row) => {
            const matches = (!cust || row.dataset.customerId === cust) && row.dataset.currency === curr;
            row.hidden = !matches;
            const allocInput = row.querySelector('.bl-alloc-input');
            const idInput = row.querySelector('.bl-inv-id-input');
            if (!matches) {
                allocInput.value = '';
                allocInput.disabled = true;
                idInput.disabled = true;
            } else {
                allocInput.disabled = false;
                idInput.disabled = false;
                visibleCount++;
            }
        });

        if (noEligibleMsg) {
            noEligibleMsg.hidden = visibleCount > 0;
        }
        recalc();
    }

    function recalc() {
        const meta = currentCurrencyMeta();
        const paymentMinor = parseMinor(amountInput.value, meta.precision);
        let allocatedMinor = 0;
        let warning = '';

        if (Number.isNaN(paymentMinor)) {
            warning = 'Le montant du paiement est invalide pour la devise ' + meta.code + '.';
        }

        rows.forEach((row) => {
            if (row.hidden) return;
            const input = row.querySelector('.bl-alloc-input');
            const val = parseMinor(input.value, meta.precision);
            const balance = Number(row.dataset.balance || 0);
            if (Number.isNaN(val)) {
                warning = 'Un montant d’imputation est invalide.';
                return;
            }
            if (val > balance) {
                warning = 'Une imputation dépasse le solde restant dû d’une facture.';
            }
            allocatedMinor += val;
        });

        const safePayment = Number.isNaN(paymentMinor) ? 0 : paymentMinor;
        if (!warning && allocatedMinor > safePayment) {
            warning = 'Le total imputé dépasse le montant du paiement.';
        }

        const unallocated = Math.max(0, safePayment - allocatedMinor);
        const pct = safePayment > 0 ? Math.min(100, Math.round((allocatedMinor / safePayment) * 100)) : 0;

        sumPaymentEl.textContent = formatMinor(safePayment, meta.precision, meta.symbol);
        sumAllocatedEl.textContent = formatMinor(allocatedMinor, meta.precision, meta.symbol);
        sumUnallocatedEl.textContent = formatMinor(unallocated, meta.precision, meta.symbol);
        sumBarEl.style.width = pct + '%';

        if (warning) {
            sumWarningEl.hidden = false;
            sumWarningEl.textContent = warning;
        } else {
            sumWarningEl.hidden = true;
            sumWarningEl.textContent = '';
        }
    }

    rows.forEach((row) => {
        const input = row.querySelector('.bl-alloc-input');
        const btn = row.querySelector('.bl-fill-one');
        input.addEventListener('input', recalc);
        btn.addEventListener('click', () => {
            const meta = currentCurrencyMeta();
            const balance = Number(row.dataset.balance || 0);
            const paymentMinor = parseMinor(amountInput.value, meta.precision);
            let target = balance;
            if (!Number.isNaN(paymentMinor) && paymentMinor > 0) {
                let usedElsewhere = 0;
                rows.forEach((other) => {
                    if (other !== row && !other.hidden) {
                        const v = parseMinor(other.querySelector('.bl-alloc-input').value, meta.precision);
                        if (!Number.isNaN(v)) usedElsewhere += v;
                    }
                });
                target = Math.min(balance, Math.max(0, paymentMinor - usedElsewhere));
            } else {
                amountInput.value = toInputString(balance, meta.precision);
            }
            input.value = target > 0 ? toInputString(target, meta.precision) : '';
            recalc();
        });
    });

    if (autoBtn) {
        autoBtn.addEventListener('click', () => {
            const meta = currentCurrencyMeta();
            const paymentMinor = parseMinor(amountInput.value, meta.precision);
            if (Number.isNaN(paymentMinor) || paymentMinor <= 0) return;
            let remaining = paymentMinor;
            rows.forEach((row) => {
                if (row.hidden) return;
                const balance = Number(row.dataset.balance || 0);
                const take = Math.min(balance, remaining);
                row.querySelector('.bl-alloc-input').value = take > 0 ? toInputString(take, meta.precision) : '';
                remaining -= take;
            });
            recalc();
        });
    }

    customerSelect.addEventListener('change', filterInvoices);
    currencySelect.addEventListener('change', filterInvoices);
    methodSelect.addEventListener('change', syncMethodRequirement);
    amountInput.addEventListener('input', recalc);

    form.addEventListener('submit', () => {
        submitBtn.disabled = true;
        submitBtn.textContent = 'Enregistrement…';
    });

    syncMethodRequirement();
    filterInvoices();
})();
</script>
@endsection
