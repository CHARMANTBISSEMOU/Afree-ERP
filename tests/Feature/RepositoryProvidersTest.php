<?php

declare(strict_types=1);

namespace Tests\Feature;

use Afree\Base\Modules\RepositoryProviders;
use DomainException;
use Illuminate\Filesystem\Filesystem;
use Tests\TestCase;

final class RepositoryProvidersTest extends TestCase
{
    private string $temporaryRoot;
    private string $modulesRoot;

    protected function setUp(): void
    {
        parent::setUp();
        $this->temporaryRoot = sys_get_temp_dir().'/afree-provider-'.bin2hex(random_bytes(8));
        $this->modulesRoot = $this->temporaryRoot.'/modules';
        mkdir($this->modulesRoot, 0700, true);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->deleteDirectory($this->temporaryRoot);
        parent::tearDown();
    }

    public function test_provider_discovery_does_not_require_organization_manifest(): void
    {
        $namespace = 'Afree\\ProviderWithoutOrg';
        $package = $this->makePackage('afree_provider_without_org', $namespace);
        $provider = $namespace.'\\FixtureProvider';
        $this->manifest($package, $provider);
        self::assertFileDoesNotExist($this->modulesRoot.'/afree_org/module.json');

        self::assertSame(
            [$provider],
            (new RepositoryProviders())->load($this->modulesRoot, includeTests: true),
        );
    }

    public function test_reviewed_package_with_manifest_registers_without_editing_root_composer(): void
    {
        $dir = $this->makePackage();
        $loader = new RepositoryProviders();
        $loader->register($this->app, $this->modulesRoot);
        self::assertFalse($this->app->bound('afree.fixture.check'));
        $this->manifest($dir, 'Afree\\ProviderFixture\\FixtureProvider');
        $loader->register($this->app, $this->modulesRoot);
        self::assertSame('registered', $this->app->make('afree.fixture.check'));
    }

    public function test_provider_must_belong_to_the_package(): void
    {
        $dir = $this->makePackage();
        $this->manifest($dir, 'Afree\\OutsidePackage\\ForeignProvider');
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('Provider ou autoload non déclaré');
        (new RepositoryProviders())->register($this->app, $this->modulesRoot);
    }

    private function makePackage(
        string $id = 'afree_provider_fixture',
        string $namespace = 'Afree\\ProviderFixture',
    ): string
    {
        $dir = $this->modulesRoot.'/'.$id;
        mkdir($dir.'/src', 0700, true);
        file_put_contents($dir.'/composer.json', json_encode([
            'autoload' => ['psr-4' => [$namespace.'\\' => 'src/']],
            'extra' => ['laravel' => ['providers' => [$namespace.'\\FixtureProvider']]],
        ], JSON_THROW_ON_ERROR));
        $source = <<<'PHP'
<?php
namespace Afree\ProviderFixture;
final class FixtureProvider extends \Illuminate\Support\ServiceProvider
{
    public function register(): void
    {
        $this->app->instance('afree.fixture.check', 'registered');
    }
}
PHP;
        file_put_contents($dir.'/src/FixtureProvider.php', str_replace('Afree\\ProviderFixture', $namespace, $source));
        return $dir;
    }

    private function manifest(string $dir, string $provider): void
    {
        file_put_contents($dir.'/module.json', json_encode([
            'id' => basename($dir),
            'version' => '1.0.0',
            'table_prefix' => 'fixture_',
            'provider' => $provider,
            'dependencies' => ['required' => ['afree_base' => '^1.0']],
        ], JSON_THROW_ON_ERROR));
    }
}
