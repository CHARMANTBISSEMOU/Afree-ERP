<?php

declare(strict_types=1);

// Texts of the CSV import error file (M2-D).
return [
    'columns' => ['line' => 'Line', 'name' => 'Name', 'status' => 'Result', 'reason' => 'Reason'],
    'status' => ['created' => 'Created', 'skipped' => 'Set aside', 'failed' => 'Rejected'],
    'fields' => [
        'row' => 'Line', 'name' => 'Name', 'kind' => 'Type', 'is_customer' => 'Customer', 'is_supplier' => 'Supplier',
        'roles' => 'Roles', 'trade_name' => 'Trade name', 'tax_id' => 'Tax ID', 'email' => 'E-mail',
        'phone' => 'Phone', 'website' => 'Website', 'notes' => 'Notes',
    ],
    'errors' => [
        'required' => 'required',
        'too_long' => 'too long',
        'invalid' => 'invalid value',
        'invalid_boolean' => 'answer yes or no',
        'column_count' => 'the number of columns does not match the header',
        'duplicate_tax_id' => 'tax ID already used',
        'possible_duplicate' => 'looks like record :context (possible duplicate)',
        'forbidden' => 'you cannot create this role (:context)',
        'roles' => ['required' => 'at least one role (customer or supplier) is required'],
    ],
];
