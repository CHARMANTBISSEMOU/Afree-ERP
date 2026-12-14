<?php

declare(strict_types=1);

namespace Tests\Unit;

use Afree\Base\Modules\DependencyResolver;
use DomainException;
use PHPUnit\Framework\TestCase;

final class DependencyResolverTest extends TestCase
{
    private function m(string $version, array $required = [], array $optional = [], array $extra = []): array
    {
        return ['version' => $version, 'dependencies' => ['required' => ['afree_base' => '^1.0'] + $required, 'optional' => $optional]] + $extra;
    }

    public function test_orders_dependencies_first_and_is_deterministic(): void
    {
        $manifests = [
            'afree_sales' => $this->m('1.0.0', ['afree_partners' => '^1.0', 'afree_catalog' => '^1.0']),
            'afree_partners' => $this->m('1.2.0'),
            'afree_catalog' => $this->m('1.0.3'),
        ];
        self::assertSame(['afree_catalog', 'afree_partners', 'afree_sales'], (new DependencyResolver)->order($manifests));
    }

    public function test_optional_dependency_present_is_loaded_first(): void
    {
        $manifests = [
            'afree_sales' => $this->m('1.0.0', [], ['afree_inventory' => '^1.0']),
            'afree_inventory' => $this->m('1.0.0'),
        ];
        self::assertSame(['afree_inventory', 'afree_sales'], (new DependencyResolver)->order($manifests));
    }

    public function test_optional_dependency_absent_is_fine(): void
    {
        self::assertSame(['afree_sales'], (new DependencyResolver)->order(['afree_sales' => $this->m('1.0.0', [], ['afree_inventory' => '^1.0'])]));
    }

    public function test_incompatible_version_of_a_dependency_is_refused(): void
    {
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('afree_partners ^2.0');
        (new DependencyResolver)->order([
            'afree_sales' => $this->m('1.0.0', ['afree_partners' => '^2.0']),
            'afree_partners' => $this->m('1.2.0'),
        ]);
    }

    public function test_incompatible_optional_version_is_refused_when_present(): void
    {
        $this->expectException(DomainException::class);
        (new DependencyResolver)->order([
            'afree_sales' => $this->m('1.0.0', [], ['afree_inventory' => '^2.0']),
            'afree_inventory' => $this->m('1.0.0'),
        ]);
    }

    public function test_missing_required_dependency_is_refused(): void
    {
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('afree_partners');
        (new DependencyResolver)->order(['afree_sales' => $this->m('1.0.0', ['afree_partners' => '^1.0'])]);
    }

    public function test_platform_version_must_satisfy_afree_base_range(): void
    {
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('afree_base');
        (new DependencyResolver)->order(['afree_sales' => $this->m('1.0.0')], '2.0.0');
    }

    public function test_compatibility_with_afree_erp_is_checked(): void
    {
        $this->expectException(DomainException::class);
        (new DependencyResolver)->order(['afree_sales' => $this->m('1.0.0', [], [], ['compatibility' => ['afree_erp' => '>=2.0.0']])]);
    }

    public function test_cycle_is_refused_with_its_path(): void
    {
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('afree_a → afree_b → afree_a');
        (new DependencyResolver)->order([
            'afree_a' => $this->m('1.0.0', ['afree_b' => '^1.0']),
            'afree_b' => $this->m('1.0.0', ['afree_a' => '^1.0']),
        ]);
    }

    public function test_active_required_dependents_block_deactivation(): void
    {
        $manifests = [
            'afree_sales' => $this->m('1.0.0', ['afree_partners' => '^1.0']),
            'afree_crm' => $this->m('1.0.0', [], ['afree_partners' => '^1.0']),
            'afree_partners' => $this->m('1.0.0'),
        ];
        $r = new DependencyResolver;
        self::assertSame(['afree_sales'], $r->activeRequiredDependentsOf('afree_partners', $manifests, ['afree_sales', 'afree_crm', 'afree_partners']));
        self::assertSame([], $r->activeRequiredDependentsOf('afree_partners', $manifests, ['afree_crm', 'afree_partners']));
    }
}
