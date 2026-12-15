<?php

declare(strict_types=1);

return [
    'title' => 'Customer payments',
    'recorded' => 'Payment recorded successfully.',
    'replayed' => 'Idempotent replay: existing payment returned without duplicate.',
    'allocated' => 'Allocation recorded successfully.',
    'methods' => [
        'cash' => 'Cash',
        'bank_transfer' => 'Bank transfer',
        'check' => 'Check',
        'mobile_money' => 'Mobile Money',
    ],
    'statuses' => [
        'draft' => 'Draft',
        'issued' => 'Issued',
        'partially_paid' => 'Partially paid',
        'partially_credited' => 'Partially credited',
        'settled' => 'Settled by payment and credit note',
        'credited' => 'Fully credited',
        'paid' => 'Paid',
        'cancelled' => 'Cancelled',
    ],
    'export' => [
        'payments_label' => 'Export CSV',
        'receivables_label' => 'Export CSV',
    ],
];
