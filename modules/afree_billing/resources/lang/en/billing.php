<?php

declare(strict_types=1);

return [
    'module_name' => 'Billing',
    'payments' => [
        'title' => 'Customer Payments',
        'subtitle' => 'Record manual customer payments, allocate them across one or more invoices, and track unallocated balances.',
        'new' => 'Record payment',
        'manual_notice' => 'Manual entry only: select the method already used by the customer (cash, bank transfer, check, or Mobile Money). No external gateway or bank debit is executed.',
        'methods' => [
            'cash' => 'Cash',
            'bank_transfer' => 'Bank transfer',
            'check' => 'Check',
            'mobile_money' => 'Mobile Money',
        ],
        'recorded_success' => 'Payment of :amount has been recorded.',
        'replayed_notice' => 'Request already processed: existing payment returned without duplication.',
        'allocated_success' => 'Allocation of :amount has been recorded.',
    ],
    'receivables' => [
        'title' => 'Receivables & Overdue',
        'subtitle' => 'Monitor open customer balances, flag overdue invoices, and collect remaining amounts.',
        'detect_overdue' => 'Check overdue invoices',
        'detected_notice' => ':count new overdue invoice event(s) published.',
    ],
    'statuses' => [
        'draft' => 'Draft',
        'issued' => 'Issued',
        'partially_paid' => 'Partially paid',
        'paid' => 'Paid',
        'cancelled' => 'Cancelled',
    ],
    'errors' => [
        'duplicate_payment' => 'A payment with this idempotency key has already been recorded.',
        'overpayment_payment' => 'Total allocated amount exceeds the available payment amount.',
        'overpayment_invoice' => 'Allocated amount exceeds remaining balance on invoice :invoice.',
        'invoice_not_payable' => 'Invoice :invoice cannot receive a payment (status: :status).',
        'currency_mismatch' => 'Invoice currency (:invoice_currency) does not match payment currency (:payment_currency).',
        'customer_mismatch' => 'Invoice :invoice does not belong to the selected customer.',
        'invalid_payment' => 'Payment input is invalid.',
    ],
];
