<?php

declare(strict_types=1);

return [
    'common' => [
        'home' => 'Overview',
        'module' => 'Reporting',
        'reports' => 'Reports',
        'not_provided' => 'Not provided',
        'open' => 'Open report →',
        'apply_filters' => 'Apply filters',
        'export_csv' => 'Export CSV',
        'export_pdf' => 'Export PDF',
        'no_runs' => 'No report runs recorded for this organization.',
        'recent_runs' => 'Recent runs',
    ],
    'filters' => [
        'date_from' => 'Start date',
        'date_to' => 'End date',
        'timezone' => 'Timezone',
        'period' => 'Displayed period',
        'currency' => 'Currency',
        'last_updated' => 'Last updated',
    ],
    'states' => [
        'active' => 'Active source',
        'active_empty' => 'Active source — no data for this period (0)',
        'unavailable' => 'Data unavailable',
        'delayed' => 'Delayed feed (check last update)',
    ],
    'export' => [
        'report' => 'Report',
        'period' => 'Period',
        'currency' => 'Currency',
        'source_status' => 'Source status',
        'last_updated' => 'Last updated',
    ],
    'summary' => [
        'orders_count' => 'Orders count',
        'total_amount' => 'Total sales',
        'invoiced_total' => 'Total invoiced',
        'paid_total' => 'Total collected',
        'remaining_total' => 'Remaining due',
    ],
    'reports' => [
        'index_title' => 'Reports and exports',
        'index_description' => 'Browse predefined business reports and export them with the same filters and permissions.',
        'sales' => [
            'title' => 'Sales report',
            'description' => 'Validated orders over the filtered period, separate from drafts and payments.',
            'columns' => [
                'date' => 'Date',
                'reference' => 'Order reference',
                'customer' => 'Customer',
                'status' => 'Status',
                'amount' => 'Amount',
            ],
        ],
        'invoices_payments' => [
            'title' => 'Invoices and payments tracking',
            'description' => 'Separates invoiced amounts, collected payments, and remaining balance after credit notes or cancellations.',
            'columns' => [
                'date' => 'Issue date',
                'invoice' => 'Invoice',
                'customer' => 'Customer',
                'invoiced' => 'Invoiced',
                'paid' => 'Collected',
                'remaining' => 'Remaining due',
                'status' => 'Status',
            ],
        ],
    ],
    'errors' => [
        'invalid_currency' => 'This currency is not supported.',
        'unknown_report' => 'The requested report does not exist.',
        'invalid_timezone' => 'The provided timezone is invalid.',
        'invalid_date' => 'Date format must be YYYY-MM-DD.',
        'invalid_period' => 'End date must be on or after start date.',
        'invalid_format' => 'Export format must be csv or pdf.',
    ],
];
