<?php

declare(strict_types=1);

return [
    'title' => 'Commercial history',
    'latest' => 'The 10 most recent records in each category.',
    'sections' => ['sales_orders' => 'Customer orders', 'invoices' => 'Customer invoices', 'purchase_orders' => 'Supplier orders'],
    'fields' => ['reference' => 'Reference', 'date' => 'Date', 'status' => 'Status', 'total' => 'Total incl. tax'],
    'empty' => 'No transactions recorded.',
    'unavailable' => 'History is unavailable. Check whether the module is active and whether you have viewing permission.',
    'unnumbered' => 'Unnumbered invoice',
    'other_status' => 'See details',
    'statuses' => [
        'draft' => 'Draft', 'validated' => 'Validated', 'partially_delivered' => 'Partially delivered', 'delivered' => 'Delivered',
        'submitted' => 'Submitted', 'pending_approval' => 'Awaiting approval', 'open' => 'Open',
        'partially_received' => 'Partially received', 'received' => 'Received', 'cancelled' => 'Cancelled',
        'issued' => 'Issued', 'paid' => 'Paid', 'partially_paid' => 'Partially paid', 'overdue' => 'Overdue', 'credited' => 'Credited',
    ],
];
