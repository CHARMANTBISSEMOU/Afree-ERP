<?php

declare(strict_types=1);
return [
    'module_id' => 'afree_hr',
    'table_prefix' => 'hr_',
    'permissions_fallback' => false,
    'documents_disk' => 'local',
    'documents_directory' => 'hr/contracts',
    'max_document_kb' => 10240,
    'demo_organization_id' => env('HR_DEMO_ORGANIZATION_ID', '00000000-0000-4000-8000-000000000001'),
    'timezone' => env('HR_TIMEZONE', 'Africa/Douala'),
];
