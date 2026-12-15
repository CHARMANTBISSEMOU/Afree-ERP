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
        @if($canReadInvoices ?? false)
            <a href="{{ route('billing.invoices.index') }}">Factures</a>
        @endif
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

    <section class="bl-panel bl-lookup-card" aria-labelledby="lookup-heading">
        <div class="bl-panel-head">
            <div>
                <h2 id="lookup-heading">Charger une facture par son numéro</h2>
                <p class="bl-sub" style="margin-top:.2rem">Saisissez le numéro d’une facture émise (ex. <strong>FAC-2026-0001</strong>) pour charger ses détails et pré-remplir le paiement.</p>
            </div>
        </div>

        <form method="get"
              action="{{ route('billing.payments.create') }}"
              id="invoice-lookup-form"
              data-lookup-url="{{ route('billing.payments.lookup-invoice') }}"
              class="bl-lookup-bar">
            <div class="bl-field">
                <label for="invoice_number_lookup">Numéro de facture</label>
                <input id="invoice_number_lookup"
                       class="bl-lookup-input"
                       type="text"
                       name="invoice_number"
                       list="open-invoice-numbers"
                       value="{{ $requestedInvoiceNumber !== '' ? $requestedInvoiceNumber : ($loadedInvoice['invoice_number'] ?? '') }}"
                       placeholder="Ex : FAC-2026-0001"
                       autocomplete="off">
                <datalist id="open-invoice-numbers">
                    @foreach($invoices as $inv)
                        <option value="{{ $inv['invoice_number'] }}">{{ $inv['customer_name'] }} — Solde {{ $inv['balance_formatted'] }}</option>
                    @endforeach
                </datalist>
            </div>
            <button type="submit" id="btn-lookup-invoice" class="bl-btn">Charger la facture</button>
            <button type="button" id="btn-clear-loaded-invoice" class="bl-btn bl-btn--secondary" @if($loadedInvoice === null) hidden @endif>Effacer</button>
        </form>

        <div id="lookup-feedback"
             role="status"
             aria-live="polite"
             class="bl-lookup-feedback {{ $lookupError ? 'bl-lookup-feedback--error' : ($loadedInvoice ? 'bl-lookup-feedback--ok' : '') }}"
             @if(!$lookupError && !$loadedInvoice) hidden @endif>
            @if($lookupError)
                {{ $lookupError }}
            @elseif($loadedInvoice)
                Facture {{ $loadedInvoice['invoice_number'] }} chargée : client, devise et solde pré-remplis (vous pouvez ajuster le montant pour un paiement partiel).
            @endif
        </div>

        <div id="loaded-invoice-card" class="bl-lookup-summary" @if($loadedInvoice === null) hidden @endif>
            <div class="bl-lookup-summary-head">
                <div>
                    <strong class="bl-strong" id="loaded-inv-number">{{ $loadedInvoice['invoice_number'] ?? '' }}</strong>
                    <span class="bl-sub" id="loaded-inv-customer" style="display:inline;margin-left:.45rem">{{ $loadedInvoice['customer_name'] ?? '' }}</span>
                </div>
                <span class="bl-pill {{ ($loadedInvoice['is_overdue'] ?? false) ? 'bl-pill--overdue' : (($loadedInvoice['status'] ?? '') === 'partially_paid' ? 'bl-pill--partial' : 'bl-pill--issued') }}" id="loaded-inv-status">
                    @if($loadedInvoice['is_overdue'] ?? false)
                        En retard
                    @elseif(($loadedInvoice['status'] ?? '') === 'partially_paid')
                        Partiellement payée
                    @else
                        Émise
                    @endif
                </span>
            </div>
            <div class="bl-lookup-metrics">
                <div class="bl-lookup-metric">
                    <span>Échéance</span>
                    <strong id="loaded-inv-due">
                        @if(!empty($loadedInvoice['due_date']))
                            {{ \Illuminate\Support\Carbon::parse($loadedInvoice['due_date'])->format('d/m/Y') }}
                        @else
                            Sans échéance
                        @endif
                    </strong>
                </div>
                <div class="bl-lookup-metric">
                    <span>Montant total</span>
                    <strong id="loaded-inv-total">{{ $loadedInvoice['total_formatted'] ?? '—' }}</strong>
                </div>
                <div class="bl-lookup-metric">
                    <span>Déjà payé</span>
                    <strong id="loaded-inv-paid">{{ $loadedInvoice['paid_formatted'] ?? '—' }}</strong>
                </div>
                <div class="bl-lookup-metric" id="loaded-inv-credited-wrap" @if(($loadedInvoice['credited_amount'] ?? 0) <= 0) hidden @endif>
                    <span>Avoirs déduits</span>
                    <strong id="loaded-inv-credited">{{ $loadedInvoice['credited_formatted'] ?? '0' }}</strong>
                </div>
                <div class="bl-lookup-metric bl-lookup-metric--accent">
                    <span>Solde restant dû</span>
                    <strong id="loaded-inv-balance">{{ $loadedInvoice['balance_formatted'] ?? '—' }}</strong>
                </div>
            </div>
        </div>
    </section>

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
                            <input id="amount" type="text" name="amount" inputmode="decimal" value="{{ $prefilledAmount }}" placeholder="Ex : 20000" required>
                            <small>Saisissez le montant exact reçu (aucun dépassement toléré).</small>
                        </div>

                        <div class="bl-field">
                            <label for="currency">Devise *</label>
                            <select id="currency" name="currency" required>
                                @foreach($currencies as $code => $meta)
                                    <option value="{{ $code }}"
                                            data-precision="{{ $meta['precision'] }}"
                                            data-symbol="{{ $meta['symbol'] }}"
                                            @selected($selectedCurrency === $code)>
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
                                        <tr class="bl-invoice-row @if($selectedInvoiceId === $inv['id']) is-loaded-invoice @endif"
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
    const lookupForm = document.getElementById('invoice-lookup-form');
    const lookupInput = document.getElementById('invoice_number_lookup');
    const lookupBtn = document.getElementById('btn-lookup-invoice');
    const clearLookupBtn = document.getElementById('btn-clear-loaded-invoice');
    const lookupFeedback = document.getElementById('lookup-feedback');
    const loadedCard = document.getElementById('loaded-invoice-card');
    const loadedNumberEl = document.getElementById('loaded-inv-number');
    const loadedCustomerEl = document.getElementById('loaded-inv-customer');
    const loadedStatusEl = document.getElementById('loaded-inv-status');
    const loadedDueEl = document.getElementById('loaded-inv-due');
    const loadedTotalEl = document.getElementById('loaded-inv-total');
    const loadedPaidEl = document.getElementById('loaded-inv-paid');
    const loadedCreditedWrap = document.getElementById('loaded-inv-credited-wrap');
    const loadedCreditedEl = document.getElementById('loaded-inv-credited');
    const loadedBalanceEl = document.getElementById('loaded-inv-balance');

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

    function showLookupFeedback(message, isError) {
        if (!lookupFeedback) return;
        if (!message) {
            lookupFeedback.hidden = true;
            lookupFeedback.textContent = '';
            lookupFeedback.className = 'bl-lookup-feedback';
            return;
        }
        lookupFeedback.hidden = false;
        lookupFeedback.textContent = message;
        lookupFeedback.className = 'bl-lookup-feedback ' + (isError ? 'bl-lookup-feedback--error' : 'bl-lookup-feedback--ok');
    }

    function formatDisplayDate(isoDate) {
        if (!isoDate) return 'Sans échéance';
        const parts = String(isoDate).split('-');
        return parts.length === 3 ? `${parts[2]}/${parts[1]}/${parts[0]}` : isoDate;
    }

    function applyLoadedInvoice(invoice) {
        if (!Array.from(customerSelect.options).some((opt) => opt.value === invoice.customer_id)) {
            const opt = document.createElement('option');
            opt.value = invoice.customer_id;
            opt.textContent = invoice.customer_name || 'Client';
            customerSelect.appendChild(opt);
        }
        customerSelect.value = invoice.customer_id;
        currencySelect.value = invoice.currency;

        filterInvoices();

        amountInput.value = invoice.balance_input || '';
        rows.forEach((row) => {
            row.classList.remove('is-loaded-invoice');
            const input = row.querySelector('.bl-alloc-input');
            if (!row.hidden && input) {
                input.value = '';
            }
        });

        const targetRow = rows.find((row) => row.dataset.invoiceId === invoice.id);
        if (targetRow) {
            targetRow.classList.add('is-loaded-invoice');
            const targetInput = targetRow.querySelector('.bl-alloc-input');
            if (targetInput) {
                targetInput.value = invoice.balance_input || '';
            }
        }

        if (loadedCard) {
            loadedCard.hidden = false;
            loadedNumberEl.textContent = invoice.invoice_number;
            loadedCustomerEl.textContent = invoice.customer_name;
            loadedDueEl.textContent = formatDisplayDate(invoice.due_date);
            loadedTotalEl.textContent = invoice.total_formatted;
            loadedPaidEl.textContent = invoice.paid_formatted;
            loadedBalanceEl.textContent = invoice.balance_formatted;
            if (Number(invoice.credited_amount || 0) > 0) {
                loadedCreditedWrap.hidden = false;
                loadedCreditedEl.textContent = invoice.credited_formatted;
            } else {
                loadedCreditedWrap.hidden = true;
            }
            if (invoice.is_overdue) {
                loadedStatusEl.className = 'bl-pill bl-pill--overdue';
                loadedStatusEl.textContent = 'En retard';
            } else if (invoice.status === 'partially_paid') {
                loadedStatusEl.className = 'bl-pill bl-pill--partial';
                loadedStatusEl.textContent = 'Partiellement payée';
            } else {
                loadedStatusEl.className = 'bl-pill bl-pill--issued';
                loadedStatusEl.textContent = 'Émise';
            }
        }

        if (clearLookupBtn) clearLookupBtn.hidden = false;
        showLookupFeedback(
            `Facture ${invoice.invoice_number} chargée : client, devise et solde pré-remplis (vous pouvez ajuster le montant pour un paiement partiel).`,
            false,
        );
        recalc();
        amountInput.focus();
    }

    if (lookupForm && lookupInput) {
        lookupForm.addEventListener('submit', async (event) => {
            const lookupUrl = lookupForm.dataset.lookupUrl;
            if (!lookupUrl) return;
            event.preventDefault();

            const rawNumber = lookupInput.value.trim();
            if (!rawNumber) {
                showLookupFeedback('Veuillez saisir un numéro de facture (ex. FAC-2026-0001).', true);
                lookupInput.focus();
                return;
            }

            if (lookupBtn) {
                lookupBtn.disabled = true;
                lookupBtn.textContent = 'Recherche…';
            }

            try {
                const res = await fetch(`${lookupUrl}?number=${encodeURIComponent(rawNumber)}`, {
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                });
                const payload = await res.json();
                if (!res.ok || !payload.ok || !payload.invoice) {
                    if (loadedCard) loadedCard.hidden = true;
                    rows.forEach((row) => row.classList.remove('is-loaded-invoice'));
                    showLookupFeedback(payload.message || 'Impossible de charger cette facture.', true);
                    return;
                }
                lookupInput.value = payload.invoice.invoice_number;
                applyLoadedInvoice(payload.invoice);
            } catch (_error) {
                showLookupFeedback('Erreur réseau lors du chargement de la facture. Réessayez.', true);
            } finally {
                if (lookupBtn) {
                    lookupBtn.disabled = false;
                    lookupBtn.textContent = 'Charger la facture';
                }
            }
        });
    }

    if (clearLookupBtn) {
        clearLookupBtn.addEventListener('click', () => {
            if (lookupInput) lookupInput.value = '';
            if (loadedCard) loadedCard.hidden = true;
            clearLookupBtn.hidden = true;
            rows.forEach((row) => row.classList.remove('is-loaded-invoice'));
            showLookupFeedback('', false);
            lookupInput?.focus();
        });
    }

    form.addEventListener('submit', () => {
        submitBtn.disabled = true;
        submitBtn.textContent = 'Enregistrement…';
    });

    syncMethodRequirement();
    filterInvoices();
})();
</script>
@endsection
