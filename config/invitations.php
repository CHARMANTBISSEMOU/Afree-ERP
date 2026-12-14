<?php

return [
    'telegram' => [
        'enabled' => (bool) env('AFREE_TELEGRAM_ENABLED', false),
        'public_url' => env('AFREE_INVITATION_PUBLIC_URL'),
        'python' => env('AFREE_TELEGRAM_PYTHON', 'python'),
        'api_id' => env('AFREE_TELEGRAM_API_ID'),
        'api_hash' => env('AFREE_TELEGRAM_API_HASH'),
        'account_id' => env('AFREE_TELEGRAM_ACCOUNT_ID'),
        'session' => env('AFREE_TELEGRAM_SESSION', storage_path('app/private/telegram/invitations.session')),
    ],
];
