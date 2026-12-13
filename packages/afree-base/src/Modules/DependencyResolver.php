<?php

declare(strict_types=1);

namespace Afree\Base\Modules;

use DomainException;

/**
 * Vérifie les dépendances entre modules (présence, versions) et calcule l'ordre de chargement.
 * Les dépendances requises et les optionnelles déjà présentes comptent pour l'ordre ; un cycle est refusé.
 */
final class DependencyResolver
{
    /**
     * @param  array<string, array<string, mixed>>  $manifests  indexés par id de module
     * @return list<string> identifiants, dépendances d'abord
     */
    public function order(array $manifests, string $platformVersion = Platform::VERSION): array
    {
        $this->assertVersions($manifests, $platformVersion);

        $state = [];
        $order = [];
        $visit = function (string $id, array $path) use (&$visit, &$state, &$order, $manifests): void {
            if (($state[$id] ?? 0) === 1) {
                throw new DomainException('Cycle de dépendances : '.implode(' → ', [...$path, $id]));
            }
            if (($state[$id] ?? 0) === 2) {
                return;
            }
            $state[$id] = 1;
            foreach ($this->edges($manifests[$id], $manifests) as $dep) {
                $visit($dep, [...$path, $id]);
            }
            $state[$id] = 2;
            $order[] = $id;
        };
        $ids = array_keys($manifests);
        sort($ids);
        foreach ($ids as $id) {
            $visit($id, []);
        }

        return $order;
    }

    /**
     * Modules actifs qui exigent (dépendance requise) le module donné : il ne peut pas être désactivé tant qu'il y en a.
     *
     * @param  array<string, array<string, mixed>>  $manifests
     * @param  list<string>  $activeIds
     * @return list<string>
     */
    public function activeRequiredDependentsOf(string $id, array $manifests, array $activeIds): array
    {
        $out = [];
        foreach ($activeIds as $other) {
            if ($other !== $id && array_key_exists($id, (array) ($manifests[$other]['dependencies']['required'] ?? []))) {
                $out[] = $other;
            }
        }
        sort($out);

        return $out;
    }

    /** @param array<string, array<string, mixed>> $manifests */
    private function assertVersions(array $manifests, string $platformVersion): void
    {
        $platform = Version::parse($platformVersion);
        foreach ($manifests as $id => $m) {
            $compat = $m['compatibility']['afree_erp'] ?? null;
            if (is_string($compat) && ! VersionConstraint::parse($compat)->satisfiedBy($platform)) {
                throw new DomainException("Module {$id} incompatible avec Afree-ERP {$platformVersion} (exige {$compat})");
            }
            foreach (['required' => true, 'optional' => false] as $kind => $mandatory) {
                foreach ((array) ($m['dependencies'][$kind] ?? []) as $dep => $range) {
                    $this->assertDependency($id, (string) $dep, (string) $range, $mandatory, $manifests, $platform);
                }
            }
        }
    }

    /** @param array<string, array<string, mixed>> $manifests */
    private function assertDependency(string $id, string $dep, string $range, bool $mandatory, array $manifests, Version $platform): void
    {
        if (! VersionConstraint::isValid($range)) {
            throw new DomainException("Module {$id} : contrainte de version invalide pour {$dep} : {$range}");
        }
        $constraint = VersionConstraint::parse($range);
        if ($dep === 'afree_base') {
            if (! $constraint->satisfiedBy($platform)) {
                throw new DomainException("Module {$id} exige afree_base {$range}, version installée : {$platform}");
            }

            return;
        }
        if (! isset($manifests[$dep])) {
            if ($mandatory) {
                throw new DomainException("Dépendance obligatoire absente : {$dep} (exigée par {$id})");
            }

            return;
        }
        $installed = $manifests[$dep]['version'] ?? null;
        if (is_string($installed) && ! $constraint->satisfiedBy($installed)) {
            throw new DomainException("Module {$id} exige {$dep} {$range}, version présente : {$installed}");
        }
    }

    /**
     * @param  array<string, mixed>  $manifest
     * @param  array<string, array<string, mixed>>  $manifests
     * @return list<string>
     */
    private function edges(array $manifest, array $manifests): array
    {
        $deps = array_merge(
            array_keys((array) ($manifest['dependencies']['required'] ?? [])),
            array_keys((array) ($manifest['dependencies']['optional'] ?? [])),
        );
        $deps = array_values(array_filter($deps, static fn (string $d): bool => $d !== 'afree_base' && isset($manifests[$d])));
        sort($deps);

        return $deps;
    }
}
