<?php
declare(strict_types=1);
namespace Tests\Unit;
use Afree\Base\Modules\ManifestRegistry;
use DomainException;
use PHPUnit\Framework\TestCase;
final class ManifestRegistryTest extends TestCase
{
    public function test_orders_required_modules_first(): void
    {
        $m=['afree_stock'=>['dependencies'=>['required'=>['afree_catalog'=>'^1.0']]],'afree_catalog'=>[]];
        self::assertSame(['afree_catalog','afree_stock'],(new ManifestRegistry)->installationOrder($m));
    }
    public function test_rejects_a_missing_dependency(): void
    {
        $this->expectException(DomainException::class);
        (new ManifestRegistry)->installationOrder(['afree_stock'=>['dependencies'=>['required'=>['afree_catalog'=>'^1.0']]]]);
    }
    public function test_rejects_a_dependency_cycle(): void
    {
        $this->expectException(DomainException::class);
        (new ManifestRegistry)->installationOrder(['afree_stock'=>['dependencies'=>['required'=>['afree_catalog'=>'^1.0']]],'afree_catalog'=>['dependencies'=>['required'=>['afree_stock'=>'^1.0']]]]);
    }
}
