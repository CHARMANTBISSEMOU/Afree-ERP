<?php

declare(strict_types=1);

namespace Afree\Base\Modules;

use Composer\Autoload\ClassLoader;
use DomainException;
use Illuminate\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use JsonException;
use ReflectionClass;

/**
 * Boots reviewed PHP packages already present in this checkout. It never
 * downloads code or treats a database setting or HTTP input as executable.
 */
final class RepositoryProviders
{
    public function register(Application $app, string $root, array $pilots = []): void
    {
        foreach ($this->load($root, $pilots, $app->environment('testing')) as $provider) {
            $app->register($provider);
        }
    }

    /** @return list<class-string<ServiceProvider>> */
    public function load(string $root, array $pilots = [], bool $includeTests = false): array
    {
        $registry = new ManifestRegistry();
        $manifests = $registry->discover($root);
        $ids = $registry->installationOrder($manifests);
        $providers = [];
        foreach ($ids as $id) {
            $providers[$id] = $manifests[$id]['provider'] ?? null;
        }
        foreach ($pilots as $id => $provider) {
            if (!isset($manifests[$id]) && is_dir($root.'/'.$id)) {
                $providers[$id] = $provider;
            }
        }

        $namespaces = [];
        $loaded = [];
        foreach ($providers as $id => $provider) {
            $package = realpath($root.'/'.$id);
            if ($package === false || is_link($root.'/'.$id) || realpath($root) !== dirname($package)) {
                throw new DomainException('Dossier de module invalide : '.$id);
            }
            if (!is_string($provider) || !preg_match('/^Afree\\\\([A-Z][A-Za-z0-9]*)\\\\(?:[A-Za-z_][A-Za-z0-9_]*\\\\)*[A-Za-z_][A-Za-z0-9_]*$/D', $provider, $match)) {
                throw new DomainException('Provider de module invalide : '.$id);
            }
            $namespace = 'Afree\\'.$match[1].'\\';
            $key = strtolower($namespace);
            if ($key === 'afree\\base\\' || isset($namespaces[$key])) {
                throw new DomainException('Espace de noms de module réservé ou en double : '.$id);
            }
            $namespaces[$key] = true;

            $metadataFile = $package.'/composer.json';
            if (!is_file($metadataFile) || is_link($metadataFile)) {
                throw new DomainException('composer.json de module introuvable : '.$id);
            }
            try {
                $meta = json_decode(file_get_contents($metadataFile), true, 24, JSON_THROW_ON_ERROR);
            } catch (JsonException $e) {
                throw new DomainException('composer.json de module invalide : '.$id, 0, $e);
            }
            $declared = $meta['extra']['laravel']['providers'] ?? [];
            $maps = $meta['autoload']['psr-4'] ?? [];
            if (!is_array($declared) || !in_array($provider, $declared, true)
                || !is_array($maps) || !array_key_exists($namespace, $maps)) {
                throw new DomainException('Provider ou autoload non déclaré par le paquet : '.$id);
            }
            if ($includeTests) {
                $dev = $meta['autoload-dev']['psr-4'] ?? [];
                if (!is_array($dev)) {
                    throw new DomainException('Autoload de test invalide : '.$id);
                }
                $maps += $dev;
            }

            $loader = new ClassLoader();
            foreach ($maps as $prefix => $dirs) {
                if (!is_string($prefix) || !str_starts_with($prefix, $namespace) || !str_ends_with($prefix, '\\')) {
                    throw new DomainException('Espace de noms hors paquet : '.$id);
                }
                foreach ((array) $dirs as $dir) {
                    $path = is_string($dir) ? realpath($package.'/'.$dir) : false;
                    if ($path === false || !is_dir($path) || !str_starts_with($path, $package.DIRECTORY_SEPARATOR)) {
                        throw new DomainException('Dossier autoload hors paquet : '.$id);
                    }
                    $loader->addPsr4($prefix, $path);
                }
            }
            $providerFile = $loader->findFile($provider);
            $expected = $providerFile ? realpath($providerFile) : false;
            if ($expected === false || !str_starts_with($expected, $package.DIRECTORY_SEPARATOR)) {
                throw new DomainException('Fichier du provider introuvable : '.$id);
            }
            // Avoid accumulating identical SPL loaders when PHPUnit reboots Laravel.
            $this->attachLoader($package.'|'.(int) $includeTests, $loader);
            if (!class_exists($provider) || !is_subclass_of($provider, ServiceProvider::class)
                || realpath((string) (new ReflectionClass($provider))->getFileName()) !== $expected) {
                throw new DomainException('Provider Laravel incompatible : '.$id);
            }
            $loaded[] = $provider;
        }
        return $loaded;
    }

    private function attachLoader(string $key, ClassLoader $loader): void
    {
        /** @var array<string, ClassLoader> $loaders */
        static $loaders = [];
        if (isset($loaders[$key])) {
            $loaders[$key]->unregister();
        }
        $loader->register();
        $loaders[$key] = $loader;
    }
}
