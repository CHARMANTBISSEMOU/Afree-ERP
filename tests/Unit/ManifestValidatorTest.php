<?php

declare(strict_types=1);

namespace Tests\Unit;

use Afree\Base\Modules\ManifestRegistry;
use Afree\Base\Modules\ManifestValidator;
use DomainException;
use PHPUnit\Framework\TestCase;

final class ManifestValidatorTest extends TestCase
{
    private function base(array $extra = []): array
    {
        return array_replace_recursive([
            'id' => 'afree_sales', 'version' => '1.0.0', 'table_prefix' => 'sales_',
            'dependencies' => ['required' => ['afree_base' => '^1.0']],
        ], $extra);
    }

    /** @return array<string, mixed> */
    private function ext(string $id): array
    {
        return ['target' => 'sidebar.sales', 'id' => $id, 'label' => 'L', 'route' => 'sales.x', 'permission' => 'sales.order.read', 'order' => 10];
    }

    public function test_a_complete_manifest_is_valid(): void
    {
        $m = $this->base([
            'namespace' => 'Afree\\Sales', 'provider' => 'Afree\\Sales\\SalesServiceProvider',
            'permissions' => ['sales.order.read', ['code' => 'sales.order.create', 'label' => 'Créer']],
            'services' => ['provides' => [['contract' => 'Afree\\Sales\\Contracts\\Services\\OrderQuery', 'implementation' => 'Afree\\Sales\\Infra\\Q']],
                'uses' => [['contract' => 'Afree\\Inventory\\Contracts\\Services\\StockReservationGateway', 'optional' => true, 'fallback' => 'Afree\\Sales\\Null']]],
            'events' => ['publishes' => [['event' => 'Afree\\Sales\\Contracts\\Events\\OrderCreated', 'version' => 1]],
                'consumes' => [['event' => 'Afree\\Partners\\Contracts\\Events\\CustomerArchived', 'version' => 1, 'listener' => 'Afree\\Sales\\Listeners\\L']]],
            'ui_extensions' => [$this->ext('sales.a'), $this->ext('sales.b')],
            'schedules' => [['command' => 'sales:expire', 'cron' => '0 2 * * *']],
        ]);
        self::assertSame([], (new ManifestValidator)->errors($m));
    }

    public function test_afree_base_is_required(): void
    {
        $m = $this->base();
        $m['dependencies']['required'] = [];
        self::assertStringContainsString('afree_base', (new ManifestValidator)->errors($m)[0]);
    }

    public function test_permission_must_use_the_module_prefix_and_three_segments(): void
    {
        $errors = (new ManifestValidator)->errors($this->base(['permissions' => ['purchase.order.read', 'sales.order', 'sales.order.read', 'sales.order.read']]));
        self::assertCount(3, $errors);
        self::assertStringContainsString('en double', $errors[2]);
    }

    public function test_contracts_must_live_under_contracts_namespaces(): void
    {
        $errors = (new ManifestValidator)->errors($this->base([
            'services' => ['provides' => [['contract' => 'Afree\\Sales\\Infra\\OrderQuery', 'implementation' => 'X']]],
            'events' => ['publishes' => [['event' => 'Afree\\Sales\\Domain\\OrderCreated', 'version' => 0]]],
        ]));
        self::assertCount(3, $errors); // service hors Contracts, événement hors Contracts, version < 1
    }

    public function test_optional_service_needs_a_fallback_and_consumed_event_a_listener(): void
    {
        $errors = (new ManifestValidator)->errors($this->base([
            'services' => ['uses' => [['contract' => 'Afree\\Inventory\\Contracts\\Services\\G', 'optional' => true]]],
            'events' => ['consumes' => [['event' => 'Afree\\Partners\\Contracts\\Events\\E', 'version' => 1]]],
        ]));
        self::assertCount(2, $errors);
    }

    public function test_duplicate_extension_ids_and_bad_cron_are_rejected(): void
    {
        $errors = (new ManifestValidator)->errors($this->base([
            'permissions' => ['sales.order.read'],
            'ui_extensions' => [$this->ext('sales.a'), $this->ext('sales.a')],
            'schedules' => [['command' => 'x', 'cron' => '* * *']],
        ]));
        self::assertCount(2, $errors);
    }

    public function test_provider_must_belong_to_the_declared_namespace(): void
    {
        $errors = (new ManifestValidator)->errors($this->base(['namespace' => 'Afree\\Sales', 'provider' => 'Afree\\Other\\P']));
        self::assertCount(1, $errors);
    }

    public function test_assert_valid_throws_a_domain_exception_naming_the_module(): void
    {
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('afree_sales');
        (new ManifestValidator)->assertValid($this->base(['permissions' => ['bad']]));
    }

    public function test_invalid_version_constraints_are_reported(): void
    {
        $m = $this->base(['compatibility' => ['afree_erp' => 'bientot']]);
        $m['dependencies']['required']['afree_partners'] = '^';
        self::assertCount(2, (new ManifestValidator)->errors($m));
    }

    public function test_every_manifest_in_the_repository_passes_discovery(): void
    {
        $found = (new ManifestRegistry)->discover(dirname(__DIR__, 2).'/modules');
        self::assertArrayHasKey('afree_org', $found);
        self::assertArrayHasKey('afree_partners', $found);
    }
}
