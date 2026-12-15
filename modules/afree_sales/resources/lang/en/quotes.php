<?php

return [
    'title' => 'Quotes',
    'eyebrow' => 'Sales',
    'intro' => 'Create, send and track your quotes.',
    'new' => 'New quote',
    'empty_title' => 'No quotes',
    'empty_body' => 'No quote matches these criteria.',
    'filter' => 'Filter',
    'reset' => 'Reset',
    'all_statuses' => 'All statuses',
    'open' => 'Open',
    'statuses' => ['draft' => 'Draft', 'sent' => 'Sent', 'accepted' => 'Accepted', 'refused' => 'Refused', 'expired' => 'Expired'],
    'fields' => [
        'number' => 'Number', 'customer' => 'Customer', 'customer_id' => 'Customer ID',
        'customer_choose' => 'Choose a customer',
        'product_choose' => 'Choose a product',
        'sku_alt' => 'or enter the SKU',
        'customer_hint' => 'Customer identifier (UUID), shown on the customer record.',
        'issued_on' => 'Quote date', 'valid_until' => 'Valid until', 'status' => 'Status', 'notes' => 'Notes',
        'from' => 'From', 'to' => 'To', 'search_customer' => 'Customer (name or reference)',
        'sku' => 'Item reference', 'label' => 'Description', 'quantity' => 'Quantity', 'unit_price' => 'Unit price excl. tax',
        'discount' => 'Discount %', 'tax' => 'Tax %', 'total_excl' => 'Total excl. tax', 'tax_total' => 'Tax', 'total_incl' => 'Total incl. tax',
    ],
    'lines_title' => 'Lines',
    'lines_hint' => 'Enter the item reference; price, tax and description come from the catalog. Empty lines are ignored.',
    'actions' => [
        'save' => 'Save', 'edit' => 'Edit', 'send' => 'Send to customer', 'accept' => 'Mark accepted',
        'reject' => 'Mark refused', 'print' => 'Print / PDF', 'create_order' => 'Create order', 'back' => 'Back to list', 'cancel' => 'Cancel',
        'confirm_accept' => 'Confirm acceptance of this quote?', 'confirm_reject' => 'Confirm refusal of this quote?',
    ],
    'flash' => [
        'created' => 'Draft quote created.', 'updated' => 'Draft saved.', 'sent' => 'Quote marked as sent.',
        'accepted' => 'Quote accepted.', 'refused' => 'Quote refused.',
    ],
    'errors' => [
        'not_editable' => 'Only a draft can be edited.',
        'unknown_sku' => 'Item not found or archived: :sku.',
        'no_lines' => 'Add at least one line with an item reference.',
        'customer' => 'Customer not found or archived.',
    ],
    'print' => ['title' => 'Quote', 'to' => 'Customer', 'payment_term' => 'Payment term', 'days' => 'days', 'print_now' => 'Print or save as PDF', 'validity' => 'Valid until'],
];
