<?php

declare(strict_types=1);

require_once dirname(__DIR__).'/vendor/autoload.php';

if (getenv('APP_ENV') !== 'testing') {
    throw new RuntimeException('Le bootstrap des tests de modules exige APP_ENV=testing.');
}

// PHPUnit discovers the test classes before Laravel boots its first app.
$pilots = [];
if (filter_var(getenv('AFREE_ENABLE_PARTNERS_PILOT'), FILTER_VALIDATE_BOOL)) {
    $pilots['afree_partners'] = 'Afree\Partners\PartnersServiceProvider';
}
(new \Afree\Base\Modules\RepositoryProviders())->load(dirname(__DIR__).'/modules', $pilots, includeTests: true);
