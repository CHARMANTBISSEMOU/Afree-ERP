<?php

declare(strict_types=1);

namespace Afree\Base\Identity;

use Afree\Base\Tenancy\OrganizationContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use RuntimeException;
use Throwable;

final class ResetLocalRecipe
{
    public function __construct(private readonly OrganizationContext $organizations) {}

    public function allowed(Request $request): bool
    {
        if (config('afree-factory-reset.enabled') !== true
            || !in_array($request->server('REMOTE_ADDR'), ['127.0.0.1', '::1'], true)
            || !in_array($request->getHost(), ['127.0.0.1', 'localhost', '[::1]', '::1'], true)
            || !$request->user()
            || !is_string($request->attributes->get('organization_id'))) {
            return false;
        }

        $db = DB::connection();
        $schema = $db->getConfig('search_path');
        if ($db->getDriverName() !== 'pgsql'
            || !in_array($db->getConfig('host'), ['127.0.0.1', 'localhost', '::1'], true)
            || $db->getDatabaseName() !== config('afree-factory-reset.database')
            || !is_string($schema)
            || !preg_match('/^[a-z_][a-z0-9_]{0,62}$/D', $schema)
            || $schema !== config('afree-factory-reset.schema')
            || str_starts_with($schema, 'pg_')
            || $schema === 'information_schema') {
            return false;
        }

        return $this->organizations->hasRole(
            (int) $request->user()->getAuthIdentifier(),
            $request->attributes->get('organization_id'),
            'admin',
        );
    }

    public function show(Request $request): View
    {
        abort_unless($this->allowed($request), 404);

        return view('afree::identity.reset-recipe');
    }

    public function reset(Request $request): RedirectResponse
    {
        abort_unless($this->allowed($request), 404);
        if ($request->input('confirmation') !== '1') {
            return back()->withErrors(['confirmation' => 'Cochez la case pour confirmer la suppression des données.']);
        }

        $db = DB::connection();
        $schema = $db->getConfig('search_path');
        try {
            $db->transaction(function () use ($db, $schema, $request): void {
                $db->selectOne('select pg_advisory_xact_lock(hashtext(?))', ['afree-factory-reset:'.$schema]);
                $current = $db->selectOne("select current_database() as db, current_schema() as schema, current_setting('search_path') as path");
                if ($current->db !== config('afree-factory-reset.database')
                    || $current->schema !== $schema
                    || trim($current->path, '"') !== $schema
                    || $db->table('base_organizations')->count() !== 1
                    || !$db->table('base_organizations')->where('id', $request->attributes->get('organization_id'))->exists()) {
                    throw new RuntimeException('L’installation désignée n’est pas isolée.');
                }

                // Do not include tables in other schemas, descendants, or the migration history.
                // PostgreSQL refuses the entire operation if an unlisted table references a target.
                $tables = $db->select(
                    'select tablename from pg_catalog.pg_tables where schemaname = ? and tablename <> ? order by tablename',
                    [$schema, 'migrations'],
                );
                $names = array_column($tables, 'tablename');
                if (!in_array('base_organizations', $names, true) || !in_array('base_users', $names, true)) {
                    throw new RuntimeException('Le périmètre de réinitialisation est incomplet.');
                }

                $targets = array_map(
                    static fn (string $name): string => 'ONLY "'.$schema.'"."'.str_replace('"', '""', $name).'"',
                    $names,
                );
                $db->statement('TRUNCATE TABLE '.implode(', ', $targets).' RESTART IDENTITY RESTRICT');
            });
        } catch (Throwable $failure) {
            report($failure);

            return back()->withErrors(['confirmation' => 'Réinitialisation impossible. Aucune donnée de cet espace n’a été effacée.']);
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('afree.first-start');
    }
}
