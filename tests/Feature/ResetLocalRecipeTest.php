<?php

declare(strict_types=1);

namespace Tests\Feature;

use Afree\Base\Identity\ResetLocalRecipe;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ResetLocalRecipeTest extends TestCase
{
    use RefreshDatabase;

    public function test_reset_routes_require_sign_in(): void
    {
        $this->get('/profil/recette/recommencer')->assertRedirect(route('login'));
        $this->post('/profil/recette/recommencer', ['confirmation' => '1'])->assertRedirect(route('login'));
    }

    public function test_reset_is_never_available_from_a_nonlocal_host(): void
    {
        $request = Request::create('https://erp.example.invalid/profil/recette/recommencer', 'POST', server: ['REMOTE_ADDR' => '203.0.113.9']);
        $this->assertFalse(app(ResetLocalRecipe::class)->allowed($request));
    }

    public function test_local_request_without_a_signed_in_user_cannot_reset(): void
    {
        $request = Request::create('http://127.0.0.1/profil/recette/recommencer', 'POST', server: ['REMOTE_ADDR' => '127.0.0.1']);
        $this->assertFalse(app(ResetLocalRecipe::class)->allowed($request));
    }

    public function test_postgresql_reset_clears_only_the_target_schema_and_returns_to_first_start(): void
    {
        $db = DB::connection();
        if ($db->getDriverName() !== 'pgsql') {
            $this->markTestSkipped('La remise à zéro ne s’exécute que sur PostgreSQL.');
        }

        $this->assertMatchesRegularExpression('/^afree_m03_test_[a-z0-9_]+$/D', $db->getDatabaseName());
        if (! in_array($db->getConfig('host'), ['127.0.0.1', 'localhost', '::1'], true)) {
            $this->markTestSkipped('Le test destructif exige la connexion loopback de la CI PostgreSQL.');
        }

        $schema = $db->getConfig('search_path');
        $this->assertSame('public', $schema);
        config([
            'afree-factory-reset.enabled' => true,
            'afree-factory-reset.database' => $db->getDatabaseName(),
            'afree-factory-reset.schema' => $schema,
        ]);

        $keptSchema = 'reset_guard_'.bin2hex(random_bytes(5));
        $db->statement('CREATE SCHEMA "'.$keptSchema.'"');
        $db->statement('CREATE TABLE "'.$keptSchema.'".sentinels (id integer PRIMARY KEY, payload text NOT NULL)');
        $db->insert('INSERT INTO "'.$keptSchema.'".sentinels (id, payload) VALUES (?, ?)', [1, 'keep-me']);

        $data = [
            'workspace' => 'papeterie-reset',
            'name' => 'Admin de recette',
            'email' => 'reset-before@example.test',
            'password' => 'mot-de-passe-fictif-97',
            'password_confirmation' => 'mot-de-passe-fictif-97',
        ];
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->post('/premier-demarrage', $data)
            ->assertRedirect('/accueil');
        $this->assertDatabaseCount('base_organizations', 1);
        $migrationsBefore = $db->table('migrations')->count();

        $this->post('/profil/recette/recommencer', ['confirmation' => '1'])
            ->assertRedirect(route('afree.first-start'));
        $this->assertGuest();
        $this->assertDatabaseCount('base_users', 0);
        $this->assertDatabaseCount('base_organizations', 0);
        $this->assertSame($migrationsBefore, $db->table('migrations')->count());
        $this->assertSame('keep-me', $db->scalar('SELECT payload FROM "'.$keptSchema.'".sentinels WHERE id = 1'));
        $this->get('/premier-demarrage')->assertOk()->assertSee('Créer mon compte administrateur');

        $data['workspace'] = 'papeterie-renouvellee';
        $data['email'] = 'reset-after@example.test';
        $this->post('/premier-demarrage', $data)->assertRedirect('/accueil');
        $this->assertDatabaseCount('base_organizations', 1);
        $this->assertSame('keep-me', $db->scalar('SELECT payload FROM "'.$keptSchema.'".sentinels WHERE id = 1'));
    }
}
