<?php

declare(strict_types=1);

namespace Afree\Base\Identity;

use Afree\Base\Tenancy\OrganizationContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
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
        if (!app()->environment('local')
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
            || !preg_match('/^afree_[a-z0-9_]+_(?:demo|recette|test)$/D', $db->getDatabaseName())
            || !is_string($schema)
            || !preg_match('/^recette_papeterie_[a-z0-9]{1,20}$/D', $schema)) {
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
        if ($request->input('confirmation') !== 'RECOMMENCER') {
            return back()->withErrors(['confirmation' => 'Saisissez RECOMMENCER pour confirmer.']);
        }

        $db = DB::connection();
        $schema = $db->getConfig('search_path');
        $archive = 'archive_recette_'.gmdate('YmdHis').'_'.bin2hex(random_bytes(5));
        try {
            $db->transaction(function () use ($db, $schema, $archive, $request): void {
                $db->selectOne('select pg_advisory_xact_lock(hashtext(?))', [$schema]);
                $current = $db->selectOne("select current_database() as db, current_schema() as schema, current_setting('search_path') as path");
                if ($current->db !== $db->getDatabaseName() || $current->schema !== $schema
                    || trim($current->path, '"') !== $schema
                    || $db->table('base_organizations')->count() !== 1
                    || !$db->table('base_organizations')->where('id', $request->attributes->get('organization_id'))->exists()) {
                    throw new RuntimeException('Le périmètre de recette n’est plus isolé.');
                }

                // Both identifiers are restricted to lowercase letters, digits, and underscores.
                // Renaming preserves the existing fixture history; nothing is dropped or truncated.
                $db->statement('ALTER SCHEMA "'.$schema.'" RENAME TO "'.$archive.'"');
                $db->statement('CREATE SCHEMA "'.$schema.'"');
                if (Artisan::call('migrate', ['--force' => true]) !== 0
                    || $db->table('base_organizations')->exists()
                    || $db->table('base_users')->exists()) {
                    throw new RuntimeException('La nouvelle recette n’est pas prête.');
                }
            });
        } catch (Throwable $failure) {
            report($failure);

            return back()->withErrors(['confirmation' => 'Impossible de recommencer la recette. La recette actuelle a été conservée.']);
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('afree.first-start');
    }
}
