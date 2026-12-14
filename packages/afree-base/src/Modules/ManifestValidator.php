<?php

declare(strict_types=1);

namespace Afree\Base\Modules;

use DomainException;

/**
 * Contrôle le contenu d'un manifeste de module (module.json) déjà décodé.
 *
 * Les règles viennent du cahier KEYCE (§4.4) : permissions préfixées par l'id
 * court du module, contrats publics sous Contracts, événements sous
 * Contracts\Events, identifiants d'extension uniques, afree_base requis.
 * La présence de id, version et table_prefix reste vérifiée par ManifestRegistry.
 */
final class ManifestValidator
{
    /** @return list<string> */
    public function errors(array $manifest): array
    {
        $id = is_string($manifest['id'] ?? null) ? $manifest['id'] : '?';
        $short = str_starts_with($id, 'afree_') ? substr($id, 6) : $id;
        $e = [];

        $this->checkDependencies($manifest, $e);
        $this->checkNamespace($manifest, $short, $e);
        $this->checkPermissions($manifest, $short, $e);
        $this->checkServices($manifest, $e);
        $this->checkEvents($manifest, $short, $e);
        $this->checkEntries($manifest, $short, $e);
        $this->checkSchedules($manifest, $e);

        return array_map(static fn (string $m): string => $id.' : '.$m, $e);
    }

    public function assertValid(array $manifest): void
    {
        $errors = $this->errors($manifest);
        if ($errors !== []) {
            throw new DomainException('Manifeste invalide — '.implode(' ; ', $errors));
        }
    }

    /** @param list<string> $e */
    private function checkDependencies(array $m, array &$e): void
    {
        if (! array_key_exists('afree_base', (array) ($m['dependencies']['required'] ?? []))) {
            $e[] = 'afree_base doit figurer dans dependencies.required';
        }
        foreach (['required', 'optional'] as $kind) {
            foreach ((array) ($m['dependencies'][$kind] ?? []) as $dep => $range) {
                if (! is_string($range) || ! VersionConstraint::isValid($range)) {
                    $e[] = 'contrainte de version invalide pour '.$dep;
                }
            }
        }
        $compat = $m['compatibility']['afree_erp'] ?? null;
        if ($compat !== null && (! is_string($compat) || ! VersionConstraint::isValid($compat))) {
            $e[] = 'compatibility.afree_erp invalide';
        }
        $both = array_intersect_key((array) ($m['dependencies']['required'] ?? []), (array) ($m['dependencies']['optional'] ?? []));
        foreach (array_keys($both) as $dep) {
            $e[] = 'dépendance à la fois requise et optionnelle : '.$dep;
        }
    }

    /** @param list<string> $e */
    private function checkNamespace(array $m, string $short, array &$e): void
    {
        $ns = $m['namespace'] ?? null;
        $provider = $m['provider'] ?? null;
        if ($ns !== null && (! is_string($ns) || ! preg_match('/^Afree\\\\[A-Z][A-Za-z0-9]*$/D', $ns))) {
            $e[] = 'namespace invalide (attendu Afree\\Nom)';
        } elseif (is_string($ns) && is_string($provider) && ! str_starts_with($provider, $ns.'\\')) {
            $e[] = 'le provider doit appartenir au namespace du module';
        }
        if ($provider !== null && ! is_string($provider)) {
            $e[] = 'provider doit être une chaîne';
        }
    }

    /** @param list<string> $e */
    private function checkPermissions(array $m, string $short, array &$e): void
    {
        $perms = $m['permissions'] ?? [];
        if (! is_array($perms)) {
            $e[] = 'permissions doit être une liste';

            return;
        }
        $seen = [];
        foreach ($perms as $p) {
            $code = is_array($p) ? ($p['code'] ?? null) : $p;
            if (! is_string($code) || ! preg_match('/^'.preg_quote($short, '/').'(\.[a-z][a-z0-9_]*){2}$/D', $code)) {
                $e[] = 'permission invalide ou hors du préfixe « '.$short.'. » (forme module.ressource.action) : '.(is_string($code) ? $code : gettype($code));

                continue;
            }
            if (isset($seen[$code])) {
                $e[] = 'permission en double : '.$code;
            }
            $seen[$code] = true;
        }
    }

    /**
     * Deux formes acceptées :
     *  - liste de contrats fournis (forme courte, ex. Partenaires) : ["Afree\Partners\Contracts\Services\CustomerQuery", ...]
     *  - objet {provides: [{contract, implementation}], uses: [{contract, optional, fallback}]} (cahier §4.4).
     *
     * @param  list<string>  $e
     */
    private function checkServices(array $m, array &$e): void
    {
        $s = $m['services'] ?? [];
        if (! is_array($s)) {
            $e[] = 'services doit être une liste de contrats ou un objet {provides, uses}';

            return;
        }
        if (array_is_list($s)) {
            foreach ($s as $contract) {
                if (! $this->isContract($contract, 'Services')) {
                    $e[] = 'service hors de Contracts\\Services : '.(is_string($contract) ? $contract : gettype($contract));
                }
            }
            $this->checkDuplicates($s, 'service en double', $e);

            return;
        }
        foreach (array_diff(array_keys($s), ['provides', 'uses']) as $unknown) {
            $e[] = 'services : clé inconnue « '.$unknown.' » (provides ou uses attendus)';
        }
        foreach ((array) ($s['provides'] ?? []) as $row) {
            $contract = is_array($row) ? ($row['contract'] ?? null) : null;
            if (! $this->isContract($contract, 'Services')) {
                $e[] = 'service fourni hors de Contracts\\Services : '.(is_string($contract) ? $contract : '?');
            }
            if (! is_string($row['implementation'] ?? null) || $row['implementation'] === '') {
                $e[] = 'service fourni sans implémentation : '.(is_string($contract) ? $contract : '?');
            }
        }
        foreach ((array) ($s['uses'] ?? []) as $row) {
            $contract = is_array($row) ? ($row['contract'] ?? null) : null;
            if (! $this->isContract($contract, 'Services')) {
                $e[] = 'service utilisé hors de Contracts\\Services : '.(is_string($contract) ? $contract : '?');
            }
            if (($row['optional'] ?? false) === true && ! is_string($row['fallback'] ?? null)) {
                $e[] = 'service optionnel sans repli (fallback) : '.(is_string($contract) ? $contract : '?');
            }
        }
    }

    /**
     * Deux formes acceptées :
     *  - liste de noms d'événements publiés (forme courte, ex. Partenaires) : ["partners.customer.created", ...]
     *  - objet {publishes: [{event, version}], consumes: [{event, version, listener}]} (cahier §4.4).
     *
     * @param  list<string>  $e
     */
    private function checkEvents(array $m, string $short, array &$e): void
    {
        $ev = $m['events'] ?? [];
        if (! is_array($ev)) {
            $e[] = 'events doit être une liste de noms d\'événements ou un objet {publishes, consumes}';

            return;
        }
        if (array_is_list($ev)) {
            foreach ($ev as $name) {
                if (! is_string($name) || ! preg_match('/^'.preg_quote($short, '/').'(\.[a-z][a-z0-9_]*){2}$/D', $name)) {
                    $e[] = 'nom d\'événement invalide ou hors du préfixe « '.$short.'. » (forme module.ressource.action) : '.(is_string($name) ? $name : gettype($name));
                }
            }
            $this->checkDuplicates($ev, 'événement en double', $e);

            return;
        }
        foreach (array_diff(array_keys($ev), ['publishes', 'consumes']) as $unknown) {
            $e[] = 'events : clé inconnue « '.$unknown.' » (publishes ou consumes attendus)';
        }
        foreach (['publishes', 'consumes'] as $kind) {
            foreach ((array) ($ev[$kind] ?? []) as $row) {
                $event = is_array($row) ? ($row['event'] ?? null) : null;
                if (! $this->isContract($event, 'Events')) {
                    $e[] = 'événement hors de Contracts\\Events : '.(is_string($event) ? $event : '?');
                }
                if (! is_int($row['version'] ?? null) || $row['version'] < 1) {
                    $e[] = 'version d\'événement entière ≥ 1 requise : '.(is_string($event) ? $event : '?');
                }
                if ($kind === 'consumes' && ! is_string($row['listener'] ?? null)) {
                    $e[] = 'événement consommé sans listener : '.(is_string($event) ? $event : '?');
                }
            }
        }
    }

    /**
     * Entrées d'interface (ui_extensions) et menus : champs obligatoires, identifiants uniques,
     * et toute permission du préfixe du module doit être déclarée dans « permissions ».
     *
     * @param  list<string>  $e
     */
    private function checkEntries(array $m, string $short, array &$e): void
    {
        $declared = [];
        foreach ((array) ($m['permissions'] ?? []) as $p) {
            $code = is_array($p) ? ($p['code'] ?? null) : $p;
            if (is_string($code)) {
                $declared[$code] = true;
            }
        }
        $own = $short.'.';

        $seen = [];
        foreach ((array) ($m['ui_extensions'] ?? []) as $x) {
            $xid = is_array($x) ? ($x['id'] ?? null) : null;
            if (! is_string($xid) || $xid === '') {
                $e[] = 'ui_extensions : identifiant manquant';

                continue;
            }
            if (isset($seen[$xid])) {
                $e[] = 'ui_extensions : identifiant en double : '.$xid;
            }
            $seen[$xid] = true;
            foreach (['target', 'label', 'route', 'permission'] as $field) {
                if (! is_string($x[$field] ?? null) || $x[$field] === '') {
                    $e[] = 'ui_extensions « '.$xid.' » : champ '.$field.' manquant';
                }
            }
            if (! is_int($x['order'] ?? null)) {
                $e[] = 'ui_extensions « '.$xid.' » : order entier requis';
            }
            $this->checkOwnPermission($x['permission'] ?? null, $own, $declared, 'ui_extensions « '.$xid.' »', $e);
        }

        $menus = $m['menus'] ?? [];
        if (! is_array($menus) || ! array_is_list($menus)) {
            $e[] = 'menus doit être une liste';

            return;
        }
        $this->checkMenuItems($menus, $own, $declared, [], $e);
    }

    /**
     * @param  array<string, true>  $declared
     * @param  array<string, true>  $seen
     * @param  list<string>  $e
     */
    private function checkMenuItems(array $items, string $own, array $declared, array $seen, array &$e): void
    {
        foreach ($items as $item) {
            if (! is_array($item) || ! is_string($item['label'] ?? null) || $item['label'] === '') {
                $e[] = 'menus : libellé manquant';

                continue;
            }
            $label = $item['label'];
            $mid = $item['id'] ?? null;
            if ($mid !== null) {
                if (! is_string($mid) || $mid === '') {
                    $e[] = 'menus « '.$label.' » : id invalide';
                } elseif (isset($seen[$mid])) {
                    $e[] = 'menus : identifiant en double : '.$mid;
                } else {
                    $seen[$mid] = true;
                }
            }
            $children = $item['children'] ?? null;
            if ($children === null && ! is_string($item['route'] ?? null)) {
                $e[] = 'menus « '.$label.' » : route manquante';
            }
            if (isset($item['order']) && ! is_int($item['order'])) {
                $e[] = 'menus « '.$label.' » : order doit être un entier';
            }
            $this->checkOwnPermission($item['permission'] ?? null, $own, $declared, 'menus « '.$label.' »', $e);
            if ($children !== null) {
                if (! is_array($children) || ! array_is_list($children)) {
                    $e[] = 'menus « '.$label.' » : children doit être une liste';
                } else {
                    $this->checkMenuItems($children, $own, $declared, $seen, $e);
                }
            }
        }
    }

    /**
     * @param  array<string, true>  $declared
     * @param  list<string>  $e
     */
    private function checkOwnPermission(mixed $permission, string $own, array $declared, string $where, array &$e): void
    {
        if ($permission !== null && ! is_string($permission)) {
            $e[] = $where.' : permission doit être une chaîne';

            return;
        }
        if (is_string($permission) && str_starts_with($permission, $own) && ! isset($declared[$permission])) {
            $e[] = $where.' : permission non déclarée dans permissions : '.$permission;
        }
    }

    /**
     * @param  list<mixed>  $values
     * @param  list<string>  $e
     */
    private function checkDuplicates(array $values, string $message, array &$e): void
    {
        $strings = array_filter($values, 'is_string');
        foreach (array_keys(array_filter(array_count_values($strings), static fn (int $n): bool => $n > 1)) as $dup) {
            $e[] = $message.' : '.$dup;
        }
    }

    /** @param list<string> $e */
    private function checkSchedules(array $m, array &$e): void
    {
        foreach ((array) ($m['schedules'] ?? []) as $row) {
            $cron = is_array($row) ? ($row['cron'] ?? null) : null;
            if (! is_string($row['command'] ?? null) || ! is_string($cron) || count(preg_split('/\s+/', trim($cron))) !== 5) {
                $e[] = 'tâche planifiée invalide (command et cron à 5 champs requis)';
            }
        }
    }

    private function isContract(mixed $class, string $kind): bool
    {
        return is_string($class)
            && (bool) preg_match('/^Afree\\\\[A-Z][A-Za-z0-9]*\\\\Contracts\\\\'.$kind.'\\\\[A-Za-z_][A-Za-z0-9_\\\\]*$/D', $class);
    }
}
