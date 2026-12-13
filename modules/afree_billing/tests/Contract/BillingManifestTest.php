<?php

declare(strict_types=1);

namespace Afree\Billing\Tests\Contract;

use Afree\Base\Modules\ManifestRegistry;
use PHPUnit\Framework\TestCase;

final class BillingManifestTest extends TestCase
{
    public function test_manifest_and_composer_declare_same_provider_and_load_order(): void
    {
        $root = dirname(__DIR__, 4).'/modules';
        $manifests = (new ManifestRegistry)->discover($root);

        self::assertArrayHasKey('afree_billing', $manifests);
        $billing = $manifests['afree_billing'];
        self::assertSame('billing_', $billing['table_prefix']);
        self::assertSame('Afree\\Billing\\BillingServiceProvider', $billing['provider']);

        $composer = json_decode((string) file_get_contents($root.'/afree_billing/composer.json'), true, 16, JSON_THROW_ON_ERROR);
        self::assertSame([$billing['provider']], $composer['extra']['laravel']['providers']);

        $order = (new ManifestRegistry)->installationOrder($manifests);
        self::assertLessThan(
            array_search('afree_billing', $order, true),
            array_search('afree_partners', $order, true),
        );
    }
}
